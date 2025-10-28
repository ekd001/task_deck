<?php

/**
 * SPDX-FileCopyrightText: 2018 Nextcloud GmbH
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\TaskDeck\Service;

use OCA\TaskDeck\Activity\ActivityManager;
use OCA\TaskDeck\AppInfo\Application;
use OCA\TaskDeck\BadRequestException;
use OCA\TaskDeck\Cache\AttachmentCacheHelper;
use OCA\TaskDeck\Db\Acl;
use OCA\TaskDeck\Db\Attachment;
use OCA\TaskDeck\Db\AttachmentMapper;
use OCA\TaskDeck\Db\CardMapper;
use OCA\TaskDeck\Db\ChangeHelper;
use OCA\TaskDeck\InvalidAttachmentType;
use OCA\TaskDeck\NoPermissionException;
use OCA\TaskDeck\NotFoundException;
use OCA\TaskDeck\StatusException;
use OCA\TaskDeck\Validators\AttachmentServiceValidator;
use OCP\AppFramework\Db\IMapperException;
use OCP\AppFramework\Http\Response;
use OCP\IL10N;
use OCP\IUserManager;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\IGroupManager;

class AttachmentService {
	private $attachmentMapper;
	private $cardMapper;
	private $permissionService;
	private $userId;

	/** @var IAttachmentService[] */
	private $services = [];
	private $application;
	private $attachmentCacheHelper;
	private $l10n;
	private $activityManager;
	private $changeHelper;
	private IUserManager $userManager;
	private IURLGenerator $urlGenerator;
	private AttachmentServiceValidator $attachmentServiceValidator;
	private IUserSession $userSession;
	private $groupManager;

	public function __construct(
		AttachmentMapper $attachmentMapper,
		CardMapper $cardMapper,
		IUserManager $userManager,
		IURLGenerator $urlGenerator,
		ChangeHelper $changeHelper,
		PermissionService $permissionService,
		Application $application,
		AttachmentCacheHelper $attachmentCacheHelper,
		$userId,
		IL10N $l10n,
		ActivityManager $activityManager,
		AttachmentServiceValidator $attachmentServiceValidator,
		IUserSession $userSession,
		IGroupManager $groupManager
	) {
		$this->attachmentMapper = $attachmentMapper;
		$this->cardMapper = $cardMapper;
		$this->permissionService = $permissionService;
		$this->userId = $userId;
		$this->application = $application;
		$this->attachmentCacheHelper = $attachmentCacheHelper;
		$this->l10n = $l10n;
		$this->activityManager = $activityManager;
		$this->changeHelper = $changeHelper;
		$this->userManager = $userManager;
		$this->urlGenerator = $urlGenerator;
		$this->attachmentServiceValidator = $attachmentServiceValidator;
		$this->userSession = $userSession;
		 $this->groupManager = $groupManager;

		// Register shipped attachment services
		$this->registerAttachmentService('task_deck_file', FileService::class);
		$this->registerAttachmentService('file', FilesAppService::class);
	}

	/** 🔹 Enregistre un service d’attachement (inchangé) */
	public function registerAttachmentService($type, $class) {
		$this->services[$type] = $this->application->getContainer()->query($class);
	}

	public function getService($type) {
		if (isset($this->services[$type])) {
			return $this->services[$type];
		}
		throw new InvalidAttachmentType($type);
	}

	 private function isCurrentUserAdmin(): bool
    {
        $currentUser = $this->userSession->getUser();
        if (!$currentUser) {
            return false;
        }

        return $this->groupManager->isAdmin($currentUser->getUID());
    }

	public function findAll($cardId, $withDeleted = false) {
		$currentUser = $this->userSession->getUser();
		if (!is_numeric($cardId)) {
			throw new BadRequestException('card id must be a number');
		}

		if (!$currentUser) {
            throw new \Exception('User not logged in');
        }

		if (!$this->isCurrentUserAdmin()) {
            $this->permissionService->checkPermission(
                $this->cardMapper, $cardId, Acl::PERMISSION_READ
            );
        }

		$attachments = $this->attachmentMapper->findAll($cardId);
		if ($withDeleted) {
			$attachments = array_merge($attachments, $this->attachmentMapper->findToDelete($cardId, false));
		}

		foreach (array_keys($this->services) as $attachmentType) {
			$service = $this->getService($attachmentType);
			if ($service instanceof ICustomAttachmentService) {
				$attachments = array_merge($attachments, $service->listAttachments((int)$cardId));
			}
		}

		foreach ($attachments as &$attachment) {
			try {
				$service = $this->getService($attachment->getType());
				$service->extendData($attachment);
				$this->addCreator($attachment);
			} catch (InvalidAttachmentType $e) {
				// Ignorer les types inconnus
			}
		}

		return $attachments;
	}

	public function count($cardId) {
		if (!is_numeric($cardId)) {
			throw new BadRequestException('card id must be a number');
		}

		$count = $this->attachmentCacheHelper->getAttachmentCount((int)$cardId);
		if ($count === null) {
			$count = count($this->attachmentMapper->findAll($cardId));

			foreach (array_keys($this->services) as $attachmentType) {
				$service = $this->getService($attachmentType);
				if ($service instanceof ICustomAttachmentService) {
					$count += $service->getAttachmentCount((int)$cardId);
				}
			}

			$this->attachmentCacheHelper->setAttachmentCount((int)$cardId, $count);
		}

		return $count;
	}

	/**
	 * 🆕 Crée un attachement (standard ou de type "share")
	 */
	public function create($cardId, $type, $data) {
		$this->attachmentServiceValidator->check(compact('cardId', 'type'));
		$this->permissionService->checkPermission($this->cardMapper, $cardId, Acl::PERMISSION_EDIT);
		$this->attachmentCacheHelper->clearAttachmentCount((int)$cardId);

		// 🧩 Cas spécifique : attachement de type "share"
		if ($type === 'share') {
			$formatted = $this->formatShareData($data);

			$attachment = new Attachment();
			$attachment->setCardId($cardId);
			$attachment->setType('share');
			$attachment->setData(json_encode($formatted));
			$attachment->setCreatedAt(time());
			$attachment->setLastModified(time());
			$attachment->setCreatedBy($this->userId);

			$this->attachmentMapper->insert($attachment);

			$this->changeHelper->cardChanged($cardId);
			$this->activityManager->triggerEvent(
				ActivityManager::DECK_OBJECT_CARD,
				$attachment,
				ActivityManager::SUBJECT_ATTACHMENT_CREATE
			);

			return $attachment;
		}

		// 🔹 Logique d’origine pour les autres types
		$attachment = new Attachment();
		$attachment->setCardId($cardId);
		$attachment->setType($type);
		$attachment->setData($data);
		$attachment->setCreatedBy($this->userId);
		$attachment->setLastModified(time());
		$attachment->setCreatedAt(time());

		try {
			$service = $this->getService($attachment->getType());
			$service->create($attachment);

			if (!$service instanceof ICustomAttachmentService) {
				if ($attachment->getData() === null) {
					throw new StatusException($this->l10n->t('No data was provided to create an attachment.'));
				}
				$attachment = $this->attachmentMapper->insert($attachment);
			}

			$service->extendData($attachment);
			$this->addCreator($attachment);
		} catch (InvalidAttachmentType $e) {
			// juste stocker les données brutes
		}

		$this->changeHelper->cardChanged($attachment->getCardId());
		$this->activityManager->triggerEvent(ActivityManager::DECK_OBJECT_CARD, $attachment, ActivityManager::SUBJECT_ATTACHMENT_CREATE);
		return $attachment;
	}

	/**
	 * 🧱 Formatte les données issues d’un partage OCS pour le frontend
	 */
	private function formatShareData($data): array {
		if (is_object($data)) {
			$data = (array) $data;
		}

		$path = $data['path'] ?? '';
		$fileName = basename($path);
		$extension = pathinfo($fileName, PATHINFO_EXTENSION);
		$basename = pathinfo($fileName, PATHINFO_FILENAME);
		$mimetype = $data['mimetype'] ?? '';

		$shareUrl = $this->urlGenerator->getAbsoluteURL('/s/' . ($data['token'] ?? $data['id'] ?? ''));
		$hasPreview = strpos($mimetype, 'image/') === 0;

		return [
			'basename' => $basename,
			'extension' => $extension,
			'mimetype' => $mimetype,
			'url' => $shareUrl,
			'path' => $path,
			'hasPreview' => $hasPreview,
			'filesize' => $data['item_size'] ?? 0,
			'fileid' => $data['file_source'] ?? null,
			'attachmentCreator' => [
				'uid' => $data['uid_owner'] ?? $this->userId,
				'displayName' => $this->getDisplayName($data['uid_owner'] ?? $this->userId),
			],
		];
	}

	private function getDisplayName($uid): string {
		$user = $this->userManager->get($uid);
		return $user ? $user->getDisplayName() : $uid;
	}

	// 🔹 Les méthodes display, update, delete, restore et addCreator restent inchangées
	// (elles continuent à fonctionner pour tous les types, y compris share)
	/**
	 * Display the attachment
	 *
	 * @throws NoPermissionException
	 * @throws NotFoundException
	 */
	public function display(int $cardId, int $attachmentId, string $type = 'deck_file'): Response {
		try {
			$service = $this->getService($type);
		} catch (InvalidAttachmentType $e) {
			throw new NotFoundException();
		}

		if (!$service instanceof ICustomAttachmentService) {
			try {
				$attachment = $this->attachmentMapper->find($attachmentId);
			} catch (\Exception $e) {
				throw new NoPermissionException('Permission denied');
			}
			$this->permissionService->checkPermission($this->cardMapper, $attachment->getCardId(), Acl::PERMISSION_READ);

			try {
				$service = $this->getService($attachment->getType());
			} catch (InvalidAttachmentType $e) {
				throw new NotFoundException();
			}
		} else {
			$attachment = new Attachment();
			$attachment->setId($attachmentId);
			$attachment->setType($type);
			$attachment->setCardId($cardId);
			$this->permissionService->checkPermission($this->cardMapper, $attachment->getCardId(), Acl::PERMISSION_READ);
		}

		return $service->display($attachment);
	}

	/**
	 * Update an attachment with custom data
	 *
	 * @throws BadRequestException
	 * @throws NoPermissionException
	 */
	public function update(int $cardId, int $attachmentId, string $data, string $type = 'deck_file'): Attachment {
		$this->attachmentServiceValidator->check(compact('cardId', 'type', 'data'));

		try {
			$service = $this->getService($type);
		} catch (InvalidAttachmentType $e) {
			throw new NotFoundException();
		}

		if ($service instanceof ICustomAttachmentService) {
			try {
				$attachment = new Attachment();
				$attachment->setId($attachmentId);
				$attachment->setType($type);
				$attachment->setData($data);
				$attachment->setCardId($cardId);
				$service->update($attachment);
				$this->changeHelper->cardChanged($attachment->getCardId());
				return $attachment;
			} catch (\Exception $e) {
				throw new NotFoundException();
			}
		}

		try {
			$attachment = $this->attachmentMapper->find($attachmentId);
		} catch (\Exception $e) {
			throw new NoPermissionException('Permission denied');
		}

		$this->permissionService->checkPermission($this->cardMapper, $attachment->getCardId(), Acl::PERMISSION_EDIT);
		$this->attachmentCacheHelper->clearAttachmentCount($cardId);

		$attachment->setData($data);
		try {
			$service = $this->getService($attachment->getType());
			$service->update($attachment);
		} catch (InvalidAttachmentType $e) {
			// just update without further action
		}
		$attachment->setLastModified(time());
		$this->attachmentMapper->update($attachment);
		// extend data so the frontend can use it properly after creating
		$service->extendData($attachment);
		$this->addCreator($attachment);

		$this->changeHelper->cardChanged($attachment->getCardId());
		$this->activityManager->triggerEvent(ActivityManager::DECK_OBJECT_CARD, $attachment, ActivityManager::SUBJECT_ATTACHMENT_UPDATE);
		return $attachment;
	}

	/**
	 * Either mark an attachment as deleted for later removal or just remove it depending
	 * on the IAttachmentService implementation
	 *
	 * @throws NoPermissionException
	 * @throws NotFoundException
	 */
	public function delete(int $cardId, int $attachmentId, string $type = 'deck_file'): Attachment {
		if ($type === 'share') {
			try {
				$attachment = $this->attachmentMapper->find($attachmentId);
			} catch (IMapperException $e) {
				throw new NoPermissionException('Attachment not found');
			}

			$this->permissionService->checkPermission($this->cardMapper, $attachment->getCardId(), Acl::PERMISSION_EDIT);

			// Optionnel : supprimer le partage via OCS API
			try {
				$data = json_decode($attachment->getData(), true);
				if (isset($data['id'])) {
					$client = \OC::$server->getHTTPClientService()->newClient();
					$url = \OC::$server->getURLGenerator()->linkToOCS('apps/files_sharing/api/v1/shares/' . $data['id']);
					$client->delete($url, [
						'headers' => [
							'OCS-APIRequest' => 'true',
							'requesttoken' => \OC::$server->getRequest()->getRequestToken(),
						],
					]);
				}
			} catch (\Throwable $ex) {
				print_r($ex->getMessage());
			}

			// Supprimer l’attachement localement
			$this->attachmentMapper->delete($attachment);
			$this->attachmentCacheHelper->clearAttachmentCount($cardId);
			$this->changeHelper->cardChanged($cardId);
			$this->activityManager->triggerEvent(
				ActivityManager::DECK_OBJECT_CARD,
				$attachment,
				ActivityManager::SUBJECT_ATTACHMENT_DELETE
			);

			return $attachment;
		}

		try {
			$service = $this->getService($type);
		} catch (InvalidAttachmentType $e) {
			throw new NotFoundException();
		}

		if ($service instanceof ICustomAttachmentService) {
			$attachment = new Attachment();
			$attachment->setId($attachmentId);
			$attachment->setType($type);
			$attachment->setCardId($cardId);
			$service->extendData($attachment);
		} else {
			try {
				$attachment = $this->attachmentMapper->find($attachmentId);
			} catch (IMapperException $e) {
				throw new NoPermissionException('Permission denied');
			}
		}
		$this->permissionService->checkPermission($this->cardMapper, $attachment->getCardId(), Acl::PERMISSION_EDIT);

		if ($service->allowUndo()) {
			$service->markAsDeleted($attachment);
			$attachment = $this->attachmentMapper->update($attachment);
		} else {
			$service->delete($attachment);
			if (!$service instanceof ICustomAttachmentService) {
				$attachment = $this->attachmentMapper->delete($attachment);
			}
		}

		$this->attachmentCacheHelper->clearAttachmentCount($cardId);
		$this->changeHelper->cardChanged($attachment->getCardId());
		$this->activityManager->triggerEvent(ActivityManager::DECK_OBJECT_CARD, $attachment, ActivityManager::SUBJECT_ATTACHMENT_DELETE);
		return $attachment;
	}

	public function restore(int $cardId, int $attachmentId, string $type = 'deck_file'): Attachment {
		try {
			$attachment = $this->attachmentMapper->find($attachmentId);
		} catch (\Exception $e) {
			throw new NoPermissionException('Permission denied');
		}

		$this->permissionService->checkPermission($this->cardMapper, $attachment->getCardId(), Acl::PERMISSION_EDIT);
		$this->attachmentCacheHelper->clearAttachmentCount($cardId);

		try {
			$service = $this->getService($attachment->getType());
			if ($service->allowUndo()) {
				$attachment->setDeletedAt(0);
				$attachment = $this->attachmentMapper->update($attachment);
				$this->changeHelper->cardChanged($attachment->getCardId());
				$this->activityManager->triggerEvent(ActivityManager::DECK_OBJECT_CARD, $attachment, ActivityManager::SUBJECT_ATTACHMENT_RESTORE);
				return $attachment;
			}
		} catch (InvalidAttachmentType $e) {
		}
		throw new NoPermissionException('Restore is not allowed.');
	}

	private function addCreator(Attachment $attachment): Attachment {
		$createdBy = $attachment->jsonSerialize()['createdBy'] ?? '';
		$creator = [
			'displayName' => $createdBy,
			'id' => $createdBy,
			'email' => null,
		];
		if ($this->userManager->userExists($createdBy)) {
			$user = $this->userManager->get($createdBy);
			$creator['displayName'] = $user->getDisplayName();
			$creator['email'] = $user->getEMailAddress();
		}
		$extendedData = $attachment->jsonSerialize()['extendedData'] ?? [];
		$extendedData['attachmentCreator'] = $creator;
		$attachment->setExtendedData($extendedData);

		return $attachment;
	}
}
