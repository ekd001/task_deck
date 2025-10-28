<?php

namespace OCA\TaskDeck\Service;

use OCA\TaskDeck\Service\FilesService;
use OCA\TaskDeck\Service\ShareService;
use OCA\TaskDeck\Db\Attachment;
use OCA\TaskDeck\Db\CardMapper;
use OCA\TaskDeck\Db\AttachmentMapper;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\AppFramework\Db\DoesNotExistException;

class AttachmentRemakeService {
    private FilesService $filesService;
    private ShareService $shareService;
    private CardMapper $cardMapper;
    private AttachmentMapper $attachmentMapper;
    private ?string $userId;

    public function __construct(
        FilesService $filesService,
        ShareService $shareService,
        CardMapper $cardMapper,
        AttachmentMapper $attachmentMapper,
        ?string $userId
    ) {
        $this->filesService = $filesService;
        $this->shareService = $shareService;
        $this->cardMapper = $cardMapper;
        $this->attachmentMapper = $attachmentMapper;
        $this->userId = $userId;
    }

    public function addAttachment(int $cardId, array $fileData): Attachment {
		try {
			// Vérifie si la carte existe
			$card = $this->cardMapper->find($cardId);
			
			// Prépare le dossier
			$folder = $this->filesService->getAttachmentFolder();
			
			// Génère un nom de fichier unique
			$fileName = time() . '_' . $fileData['name'];
			$file = $folder->newFile($fileName);
			$file->putContent(file_get_contents($fileData['tmp_name']));
			
			// Crée le partage (convertit cardId en string si nécessaire)
			$this->shareService->shareFile($file, (string)$cardId);
			
			// Crée l'attachement
			$attachment = new Attachment();
			$attachment->setCardId($cardId);
			$attachment->setType('file');
			$attachment->setData($fileName);
			$attachment->setCreatedBy($this->userId);
			
			return $this->attachmentMapper->insert($attachment);
			
		} catch (DoesNotExistException $e) {
			throw new NotFoundException('Card not found');
		} catch (\Exception $e) {
			// Nettoyage en cas d'erreur
			if (isset($file)) {
				try {
					$file->delete();
				} catch (\Exception $deleteError) {
					// Ignorer les erreurs de suppression lors du nettoyage
				}
			}
			throw new \Exception('Failed to add attachment: ' . $e->getMessage());
		}
	}

    public function deleteAttachment(int $cardId, int $attachmentId): void {
        try {
            // Vérifie si la carte existe
            $this->cardMapper->find($cardId);
            
            // Récupère l'attachment
            $attachment = $this->attachmentMapper->find($attachmentId);
            
            // Vérifie que l'attachment appartient à la carte
            if ($attachment->getCardId() !== $cardId) {
                throw new NotPermittedException('Cannot delete attachment from this card');
            }
            
            // Récupère et supprime le fichier
            $folder = $this->filesService->getAttachmentFolder();
            $file = $folder->get($attachment->getData());
            
            // Supprime dans cet ordre pour garantir la cohérence
            $this->shareService->deleteShare($cardId, $file);
            $file->delete();
            $this->attachmentMapper->delete($attachment);
            
        } catch (DoesNotExistException $e) {
            throw new NotFoundException('Card or attachment not found');
        } catch (\Exception $e) {
            throw new \Exception('Failed to delete attachment: ' . $e->getMessage());
        }
    }
}