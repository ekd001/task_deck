<?php

/**
 * SPDX-FileCopyrightText: 2017 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */


namespace OCA\TaskDeck\Cron;

use OCA\TaskDeck\Db\AttachmentMapper;
use OCA\TaskDeck\Db\BoardMapper;
use OCA\TaskDeck\Db\CardMapper;
use OCA\TaskDeck\Db\StackMapper;
use OCA\TaskDeck\InvalidAttachmentType;
use OCA\TaskDeck\Service\AttachmentService;
use OCA\TaskDeck\Sharing\DeckShareProvider;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;

class DeleteCron extends TimedJob {

	/** @var BoardMapper */
	private $boardMapper;
	/** @var CardMapper */
	private $cardMapper;
	/** @var AttachmentService */
	private $attachmentService;
	/** @var AttachmentMapper */
	private $attachmentMapper;
	/** @var StackMapper */
	private $stackMapper;
	/** @var DeckShareProvider */
	private $task_deckShareProvider;

	public function __construct(
		ITimeFactory $time,
		BoardMapper $boardMapper,
		CardMapper $cardMapper,
		AttachmentService $attachmentService,
		AttachmentMapper $attachmentMapper,
		StackMapper $stackMapper,
		DeckShareProvider $task_deckShareProvider,
	) {
		parent::__construct($time);
		$this->boardMapper = $boardMapper;
		$this->cardMapper = $cardMapper;
		$this->attachmentService = $attachmentService;
		$this->attachmentMapper = $attachmentMapper;
		$this->stackMapper = $stackMapper;
		$this->task_deckShareProvider = $task_deckShareProvider;

		$this->setInterval(60 * 60 * 24);
		$this->setTimeSensitivity(IJob::TIME_INSENSITIVE);
	}

	/**
	 * @param $argument
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 */
	protected function run($argument) {
		$boards = $this->boardMapper->findToDelete();
		foreach ($boards as $board) {
			$this->boardMapper->delete($board);
		}

		$timeLimit = time() - (60 * 5); // 5 min buffer
		$cards = $this->cardMapper->findToDelete($timeLimit, 500);
		foreach ($cards as $card) {
			$this->cardMapper->delete($card);
		}

		$attachments = $this->attachmentMapper->findToDelete();
		foreach ($attachments as $attachment) {
			try {
				$service = $this->attachmentService->getService($attachment->getType());
				$service->delete($attachment);
			} catch (InvalidAttachmentType $e) {
				// Just delete the attachment if no service is available
			}
			$this->attachmentMapper->delete($attachment);
		}

		// Delete orphaned attachment shares
		$shares = $this->task_deckShareProvider->getOrphanedAttachmentShares();
		foreach ($shares as $share) {
			$this->task_deckShareProvider->delete($share);
		}

		$stacks = $this->stackMapper->findToDelete();
		foreach ($stacks as $stack) {
			$this->stackMapper->delete($stack);
		}
	}
}
