<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2022 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\TaskDeck;

class NotifyPushEvents {
	public const DeckBoardUpdate = 'task_deck_board_update';
	public const DeckCardUpdate = 'task_deck_card_update';
}
