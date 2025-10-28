<?php

/**
 * SPDX-FileCopyrightText: 2021 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);


namespace OCA\TaskDeck\Listeners;

use OCA\TaskDeck\Db\Card;
use OCA\TaskDeck\Event\AAclEvent;
use OCA\TaskDeck\Event\ACardEvent;
use OCA\TaskDeck\Event\CardCreatedEvent;
use OCA\TaskDeck\Event\CardDeletedEvent;
use OCA\TaskDeck\Event\CardUpdatedEvent;
use OCA\TaskDeck\Provider\DeckProvider;
use OCA\TaskDeck\Service\FullTextSearchService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\FullTextSearch\Exceptions\FullTextSearchAppNotAvailableException;
use OCP\FullTextSearch\IFullTextSearchManager;
use OCP\FullTextSearch\Model\IIndex;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/** @template-implements IEventListener<Event|ACardEvent|AAclEvent> */
class FullTextSearchEventListener implements IEventListener {

	/** @var string|null */
	private $userId;
	/** @var IFullTextSearchManager|null */
	private $manager;
	/** @var FullTextSearchService|null */
	private $service;
	/** @var LoggerInterface */
	private $logger;

	public function __construct(ContainerInterface $container, $userId) {
		$this->userId = $userId;
		$this->logger = $container->get(LoggerInterface::class);
		try {
			$this->manager = $container->get(IFullTextSearchManager::class);
			$this->service = $container->get(FullTextSearchService::class);
		} catch (\Exception $e) {
			// skipping in case FTS is not available
		}
	}

	public function handle(Event $event): void {
		if (!$event instanceof ACardEvent && !$event instanceof AAclEvent) {
			return;
		}

		try {
			if ($event instanceof CardCreatedEvent) {
				$this->manager->createIndex(
					DeckProvider::DECK_PROVIDER_ID, (string)$event->getCard()->getId(), $this->userId
				);
			}
			if ($event instanceof CardUpdatedEvent) {
				$this->manager->updateIndexStatus(
					DeckProvider::DECK_PROVIDER_ID, (string)$event->getCard()->getId(), IIndex::INDEX_CONTENT
				);
			}
			if ($event instanceof CardDeletedEvent) {
				$this->manager->updateIndexStatus(
					DeckProvider::DECK_PROVIDER_ID, (string)$event->getCard()->getId(), IIndex::INDEX_REMOVE
				);
			}

			if ($event instanceof AAclEvent) {
				$acl = $event->getAcl();
				$cards = array_map(
					static function (Card $card) {
						return (string)$card->getId();
					},
					$this->service->getCardsFromBoard($acl->getBoardId())
				);
				$this->manager->updateIndexesStatus(
					DeckProvider::DECK_PROVIDER_ID, $cards, IIndex::INDEX_META
				);
			}
		} catch (FullTextSearchAppNotAvailableException $e) {
			// Skip silently if no full text search app is available
		} catch (\Exception $e) {
			$this->logger->error('Error when handling task_deck full text search event', ['exception' => $e]);
		}
	}
}
