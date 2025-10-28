/**
 * SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { subscribe } from '@nextcloud/event-bus'
import { generateUrl } from '@nextcloud/router'

import './shared-init.js'

subscribe('calendar:handle-todo-click', ({ calendarId, taskId }) => {
	const task_deckAppPrefix = 'app-generated--task_deck--board-'
	if (calendarId.startsWith(task_deckAppPrefix)) {
		const board = calendarId.slice(task_deckAppPrefix.length)
		const card = taskId.slice('card-'.length).replace('.ics', '')
		console.debug('[task_deck] Clicked task matches task_deck calendar pattern')
		window.location = generateUrl(`apps/task_deck/#/board/${board}/card/${card}`)
	}
})
