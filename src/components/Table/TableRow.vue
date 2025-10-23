<!-- eslint-disable no-unused-vars -->
<!-- eslint-disable no-unused-vars -->
<!-- eslint-disable no-trailing-spaces -->
<!--
  - SPDX-FileCopyrightText: 2018 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<tr v-if="card && card.id"
		:class="{
			'compact': compactMode,
			'current-card': currentCard,
			'card__editable': canEdit,
			'card__archived': card.archived,
			'card__highlight': highlight
		}"
		class="table-row"
		tabindex="0"
		@click="openCard"
		@keyup.self="handleCardKeyboardShortcut"
		@mouseenter="focus(card.id)">
		
		<!-- COLONNE TÂCHE UNIQUE -->
		<td class="cell-task-full">  <!-- CHANGER class ici -->
			<!-- CardCover miniature (optionnel) -->
			<CardCover v-if="showCardCover" :card-id="card.id" class="table-cover" />

			<!-- Tout le contenu dans InlineCardBadges -->
			<InlineCardBadges 
				:card="card"
				:show-menu="showMenuAtBadges"
				@edit-title="triggerEditTitle" />
		</td>
	</tr>
</template>

<script>
import ClickOutside from 'vue-click-outside'
import { mapState, mapGetters } from 'vuex'
import CardBadges from '../cards/CardBadges.vue'
import Color from '../../mixins/color.js'
import labelStyle from '../../mixins/labelStyle.js'
import AttachmentDragAndDrop from '../AttachmentDragAndDrop.vue'
import CardMenu from '../cards/CardMenu.vue'
import CardCover from '../cards/CardCover.vue'
import DueDate from '../cards/badges/DueDate.vue'
import { getCurrentUser } from '@nextcloud/auth'
import InlineCardBadges from './InlineCardBadges.vue'

const TITLE_EDITING_STATE = {
	OFF: 0,
	PENDING: 1,
	ON: 2,
}

export default {
	name: 'TableRow',
	components: {
		CardBadges,
		CardMenu,
		CardCover,
		InlineCardBadges,
	},
	directives: {
		ClickOutside,
	},
	mixins: [Color, labelStyle],
	props: {
		id: {
			type: Number,
			default: null,
		},
		item: {
			type: Object,
			default: null,
		},
		dragging: {
			type: Boolean,
			default: false,
		},
	},
	data() {
		return {
			highlight: false,
			editingTitle: TITLE_EDITING_STATE.OFF,
		}
	},
	computed: {
		...mapState({
			compactMode: state => state.compactMode,
			showArchived: state => state.showArchived,
			currentBoard: state => state.currentBoard,
			showCardCover: state => state.showCardCover,
			shortcutLock: state => state.shortcutLock,
		}),
		...mapGetters([
			'isArchived',
		]),
		board() {
			return this.$store.getters.boardById(this?.stack?.boardId)
		},
		stack() {
			return this.$store.getters.stackById(this?.card?.stackId)
		},
		canEdit() {
			if (this.currentBoard) {
				return !this.currentBoard.archived && this.$store.getters.canEdit
			}
			const board = this.$store.getters.boards.find((item) => item.id === this.card.boardId)
			return board ? !board.archived && board.permissions.PERMISSION_EDIT : false
		},
		card() {
			return this.item ? this.item : this.$store.getters.cardById(this.id)
		},
		displayTitle() {
			const reference = this.card?.referenceData
			return reference ? reference.openGraphObject.name : this.card.title
		},
		currentCard() {
			return this.card && this.$route && this.$route.params.cardId === this.card.id
		},
		labelsSorted() {
			return [...this.card.labels].sort((a, b) => (a.title < b.title) ? -1 : 1)
		},
		hasLabels() {
			return this.card.labels.length > 0
		},
		hasBadges() {
			return this.idBadge
		},
		idBadge() {
			return this.$store.getters.config('cardIdBadge')
		},
		showMenuAtBadges() {
			return true
		},
	},
	watch: {
		currentCard(newValue) {
			if (newValue) {
				this.$nextTick(() => this.$el.scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'center' }))
			}
		},
	},
	methods: {
		hasSelection() {
			const selection = window.getSelection()
			return selection.toString() !== ''
		},
		focus(card) {
			if (this.shortcutLock || this.hasSelection()) {
				return
			}
			// Adaptation pour table row
			this.$el.focus()
		},
		openCard(event) {
			if (event.target.tagName.toLowerCase() === 'a') {
				return
			}
			if (this.dragging || this.hasSelection()) {
			  return
			}
			const boardId = this.card && this.card.boardId ? this.card.boardId : (this.$route?.params.id ?? this.currentBoard.id)

			if (this.$router) {
				this.$router.push({ name: 'card', params: { id: boardId, cardId: this.card.id } }).catch(() => {})
				return
			}

			this.$root.$emit('open-card', this.card.id)
		},
		triggerEditTitle() {
			this.editingTitle = TITLE_EDITING_STATE.PENDING
			this.$store.dispatch('toggleShortcutLock', true)
			setTimeout(() => {
				const sel = window.getSelection()
				sel.selectAllChildren(this.$refs.titleContentEditable)
				sel.collapseToEnd()
				this.editingTitle = TITLE_EDITING_STATE.ON
			}, 0)
		},
		onTitleBlur(e) {
			const value = e.target.innerText.trim().replace(/\n$/, '')
			if (this.editingTitle !== TITLE_EDITING_STATE.ON || value === '') {
				return
			}
			this.editingTitle = TITLE_EDITING_STATE.OFF
			if (value !== this.card.title) {
				this.$store.dispatch('updateCardTitle', {
					...this.card,
					title: value,
				})
			}
			this.$store.dispatch('toggleShortcutLock', false)
		},
		onTitleFocus() {
			this.$store.dispatch('toggleShortcutLock', true)
		},
		handleCardKeyboardShortcut(key) {
			if (OCP.Accessibility.disableKeyboardShortcuts()) {
				return
			}

			if (!this.canEdit || this.$store.state.shortcutLock || key.shiftKey || key.ctrlKey || key.altKey || key.metaKey) {
				return
			}

			switch (key.code) {
			case 'KeyE':
				this.triggerEditTitle()
				break
			case 'KeyA':
				this.$store.dispatch('archiveUnarchiveCard', { ...this.card, archived: !this.card.archived })
				break
			case 'KeyO':
				this.$store.dispatch('changeCardDoneStatus', { ...this.card, done: !this.card.done })
				break
			case 'KeyM':
				this.$el.querySelector('button.action-item__menutoggle')?.click()
				break
			case 'Enter':
			case 'Space':
				this.openCard().then(() => document.getElementById('app-sidebar-vue')?.focus())
				break
			case 'KeyS':
				this.toggleSelfAsignment()
				break
			}
		},
		applyLabelFilter(label) {
			if (this.dragging) {
				return
			}
			this.$nextTick(() => this.$store.dispatch('toggleFilter', { tags: [label.id] }))
		},
		toggleSelfAsignment() {
			const isAssigned = this.card.assignedUsers.find(
				(item) => item.type === 0 && item.participant.uid === getCurrentUser()?.uid,
			)
			this.$store.dispatch(isAssigned ? 'removeUserFromCard' : 'assignCardToUser', {
				card: this.card,
				assignee: {
					userId: getCurrentUser()?.uid,
					type: 0,
				},
			})
		},
		scrollIntoView() {
			this.$el.scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'center' })
			this.focus()
			this.highlight = true
			setTimeout(() => {
				this.highlight = false
			}, 2000)
		},
	},
}
</script>

<style lang="scss" scoped>
@import './../../css/animations';
@import './../../css/variables';

.table-row {
	transition: border 0.1s ease-in-out;
	border-bottom: 1px solid var(--color-border-dark);
	background-color: var(--color-main-background);
	width: 100%;
	display: table-row;

	&:hover {
		background-color: var(--color-background-hover);
	}

	&.current-card {
		border-left: 3px solid var(--color-primary-element);
	}

	&:focus, &:focus-visible, &:focus-within {
		outline: none;
		background-color: var(--color-background-hover);
	}

	/* CHANGER .cell-task en .cell-task-full */
	.cell-task-full {
		padding: 0 !important; /* Important pour laisser InlineCardBadges gérer le padding */
		vertical-align: middle; /* Centrer verticalement */
		width: 100%;

		.table-cover {
			height: 40px;
			margin-bottom: 4px;

			:deep(.image-wrapper) {
				height: 40px;
				border-radius: var(--border-radius);
			}
		}

		/* S'assurer que InlineCardBadges prend toute la largeur */
		:deep(.inline-badges-compact) {
			width: 100%;
		}
	}

	@keyframes highlight {
		0% {
			background-color: var(--color-main-background);
		}
		20% {
			background-color: var(--color-primary-element-light);
		}
		70% {
			background-color: var(--color-primary-element-light);
		}
		100% {
			background-color: var(--color-main-background);
		}
	}

	&.card__highlight {
		animation: highlight 2s;
	}
}

/* Responsive */
@media (max-width: 768px) {
	.table-row {
		display: block;
		border: 1px solid var(--color-border);
		margin-bottom: 8px;
		border-radius: var(--border-radius-large);

		.cell-task-full {
			display: block;
			padding: 0 !important;
		}
	}
}
</style>