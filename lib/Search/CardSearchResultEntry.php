<?php

/**
 * SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);


namespace OCA\TaskDeck\Search;

use OCA\TaskDeck\AppInfo\Application;
use OCA\TaskDeck\Db\Board;
use OCA\TaskDeck\Db\Card;
use OCA\TaskDeck\Db\Stack;
use OCP\Search\SearchResultEntry;

class CardSearchResultEntry extends SearchResultEntry {
	public function __construct(Board $board, Stack $stack, Card $card, $urlGenerator) {
		parent::__construct(
			$urlGenerator->getAbsoluteURL(
				$urlGenerator->imagePath(Application::APP_ID, 'card.svg')
			),
			$card->getTitle(),
			$board->getTitle() . ' » ' . $stack->getTitle(),
			$urlGenerator->linkToRouteAbsolute('task_deck.page.redirectToCard', ['cardId' => $card->getId()]),
			'icon-task_deck'
		);
	}
}
