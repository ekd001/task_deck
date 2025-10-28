<!--
  - SPDX-FileCopyrightText: 2023 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div class="board-table-container">
		<!-- En-tête avec actions -->
		<div class="table-header-with-actions">
			<div class="header-title">
				{{ t('task_deck', 'Tâches') }}
				<span class="task-count">({{ currentPageStart }}-{{ currentPageEnd }} sur {{ flattenedCards.length }})</span>
				<span class="task-count">({{ flattenedCards.length }})</span>
			</div>
			<div class="header-actions">
				<!-- Sélecteur d'éléments par page -->
				<div class="per-page-selector">
					<label for="per-page-select">{{ t('task_deck', 'Par page:') }}</label>
					<select id="per-page-select" v-model="perPage" @change="onPerPageChange">
						<option value="20">20</option>
						<option value="50">50</option>
						<option value="100">100</option>
					</select>
				</div>
			</div>
			<NcButton v-if="canEdit && !showAddTaskForm"
				type="primary"
				@click="startAddingTask">
				<template #icon>
					<PlusIcon :size="20" />
				</template>
				{{ t('task_deck', 'Ajouter une tâche') }}
			</NcButton>
		</div>

		<!-- Formulaire d'ajout de tâche -->
		<div v-if="showAddTaskForm" class="add-task-section">
			<div class="add-task-form">
				<form @submit.prevent="addNewTask" class="task-form">
					<input v-model="newTaskTitle"
						ref="newTaskInput"
						type="text"
						:placeholder="t('task_deck', 'Enter task title...')"
						required
						class="task-title-input" />
					<div class="form-actions">
						<NcButton type="primary" native-type="submit" :disabled="!newTaskTitle.trim()">
							{{ t('task_deck', 'Ajouter une tâche') }}
						</NcButton>
						<NcButton type="tertiary" @click="cancelAddTask">
							{{ t('task_deck', 'Annuler') }}
						</NcButton>
					</div>
				</form>
			</div>
		</div>

		<!-- Corps du tableau -->
		<div class="table-body">
			<table class="board-table-single-column">
				<tbody>
					<TableRow 
						v-for="card in paginatedCards" 
						:key="card.id" 
						:card="card"
						:item="card"
						:dragging="draggingCard"
						@open-card="handleOpenCard" />
				</tbody>
			</table>
		</div>

		<!-- Pagination personnalisée -->
		<TablePagination 
			v-if="showPagination"
			:current-page="currentPage"
			:total-pages="totalPages"
			@page-change="onPageChange" />

		<!-- État vide avec CTA -->
		<div v-if="isEmpty && !loading && !showAddTaskForm" class="table-empty-state">
			<NcEmptyContent :description="t('task_deck', 'No tasks yet')">
				<template #icon>
					<DeckIcon />
				</template>
				<template #action>
					<NcButton v-if="canEdit" type="primary" @click="startAddingTask">
						<template #icon>
							<PlusIcon :size="20" />
						</template>
						{{ t('task_deck', 'Create your first task') }}
					</NcButton>
				</template>
			</NcEmptyContent>
		</div>

		<!-- Loading state -->
		<div v-else-if="loading" class="table-loading-state">...</div>
	</div>
</template>

<script>
import { mapState, mapGetters } from 'vuex'
import { NcEmptyContent, NcButton, NcPagination } from '@nextcloud/vue'
import TablePagination from './TablePagination.vue'
import DeckIcon from '../icons/DeckIcon.vue'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import TableRow from './TableRow.vue'

export default {
	name: 'BoardTable',
	components: {
		NcEmptyContent,
		NcButton,
		DeckIcon,
		PlusIcon,
		TablePagination,
		TableRow,
	},
	props: {
		boardId: {
			type: Number,
			required: true,
		},
	},
	data() {
		return {
			draggingCard: false,
			loading: false,
			showAddTaskForm: false,
			newTaskTitle: '',
			addingTask: false,
			currentPage: 1,
			perPage: 10,

		}
	},
	computed: {
		...mapState({
			currentBoard: state => state.currentBoard,
			showArchived: state => state.showArchived,
		}),
		...mapGetters([
			'stacksByBoard',
			'cardsByStack',
			'canEdit',
		]),
		flattenedCards() {
			if (!this.currentBoard?.id) return []
			
			const allCards = []
			this.stacksByBoard(this.currentBoard.id).forEach(stack => {
				const stackCards = this.cardsByStack(stack.id).filter(card => {
					if (!card) return false
					if (this.showArchived) {
						return card.archived
					}
					return !card.archived
				})
				allCards.push(...stackCards)
			})
			
			return allCards
		},
		// Calculs pour la pagination
		totalItems() {
			return this.flattenedCards.length
		},
		totalPages() {
			return Math.ceil(this.totalItems / this.perPage)
		},
		paginatedCards() {
			const start = (this.currentPage - 1) * this.perPage
			const end = start + this.perPage
			return this.flattenedCards.slice(start, end)
		},
		currentPageStart() {
			return (this.currentPage - 1) * this.perPage + 1
		},
		currentPageEnd() {
			const end = this.currentPage * this.perPage
			return end > this.totalItems ? this.totalItems : end
		},
		showPagination() {
			return this.totalItems > this.perPage
		},
		isEmpty() {
			return this.flattenedCards.length === 0
		},
	},
	methods: {
		// Pagination
		onPageChange(page) {
			this.currentPage = page
			// Scroll vers le haut
			this.scrollToTop()
		},
		onPerPageChange() {
			this.currentPage = 1
			this.scrollToTop()
		},
		scrollToTop() {
			const tableBody = this.$el.querySelector('.table-body')
			if (tableBody) {
				tableBody.scrollTo({ top: 0, behavior: 'smooth' })
			}
		},
		startAddingTask() {
			this.showAddTaskForm = true
			this.$nextTick(() => {
				this.$refs.newTaskInput?.focus()
			})
		},
		cancelAddTask() {
			this.showAddTaskForm = false
			this.newTaskTitle = ''
		},

		async addNewTask() {
			if (!this.newTaskTitle.trim()) return
			
			this.addingTask = true
			try {
				// Utiliser le premier stack disponible, ou créer un défaut
				const firstStack = this.stacksByBoard(this.currentBoard.id)[0]
				const stackId = firstStack ? firstStack.id : null
				
				if (!stackId) {
					console.error('No stack available to add task')
					return
				}
				
				const newCard = await this.$store.dispatch('addCard', {
					title: this.newTaskTitle.trim(),
					stackId: stackId,
					boardId: this.currentBoard.id,
				})
				
				// Réinitialiser le formulaire
				this.newTaskTitle = ''
				this.showAddTaskForm = false
				
				// Optionnel : ouvrir la nouvelle tâche
				// this.handleOpenCard(newCard.id)
				
			} catch (error) {
				console.error('Failed to add task:', error)
			} finally {
				this.addingTask = false
			}
		},
		handleOpenCard(cardId) {
			this.$emit('open-card', cardId)
		},
	},
}
</script>

<style lang="scss" scoped>
@import '../../css/variables';

.board-table-container {
	display: flex;
	flex-direction: column;
	height: 100%;
	max-height: calc(100vh - 100px);
	background-color: var(--color-main-background);
	border-radius: var(--border-radius-large);
	overflow: hidden;
}


/* En-tête pour colonne unique */
.table-header-with-actions {
	display: flex;
	justify-content: space-between;
	align-items: center;
	padding: 16px 20px;
	background-color: var(--color-main-background);
	border-bottom: 2px solid var(--color-border);
	
	.header-title {
		font-weight: 600;
		color: var(--color-text-lighter);
		font-size: 16px;
		
		.task-count {
			color: var(--color-text-maxcontrast);
			font-size: 14px;
		}
	}

	.header-actions {
		display: flex;
		align-items: center;
		gap: 16px;
	}
	
	.per-page-selector {
		display: flex;
		align-items: center;
		gap: 8px;
		font-size: 14px;
		color: var(--color-text-maxcontrast);
		
		select {
			padding: 6px 8px;
			border: 1px solid var(--color-border);
			border-radius: var(--border-radius);
			background: var(--color-main-background);
			color: var(--color-text);
			
			&:focus {
				border-color: var(--color-primary-element);
				outline: none;
			}
		}
	}
}

/* Pagination */
.table-pagination {
	display: flex;
	justify-content: center;
	padding: 16px 20px;
	border-top: 1px solid var(--color-border);
	background-color: var(--color-main-background);
	
	:deep(.pagination) {
		display: flex;
		align-items: center;
		gap: 8px;
		
		button {
			padding: 8px 12px;
			border: 1px solid var(--color-border);
			background: var(--color-background-dark);
			border-radius: var(--border-radius);
			cursor: pointer;
			
			&:hover:not(:disabled) {
				background: var(--color-background-darker);
			}
			
			&:disabled {
				opacity: 0.5;
				cursor: not-allowed;
			}
		}
		
		.pagination-count {
			font-size: 14px;
			color: var(--color-text-maxcontrast);
			margin: 0 12px;
		}
	}
}


/* Corps du tableau avec scroll */
.table-body {
	flex: 1;
	overflow-y: auto;
	overflow-x: hidden;
	
	.board-table-single-column {
		width: 100%;
		border-collapse: collapse;
		
		/* Style pour l'en-tête de colonne */
		thead {
			position: sticky;
			top: 0;
			background-color: var(--color-main-background);
			z-index: 10;
			
			.header-task-full {
				padding: 12px 20px;
				font-weight: 600;
				color: var(--color-text-lighter);
				font-size: 14px;
				text-align: left;
				border-bottom: 2px solid var(--color-border);
			}
		}
		
		/* S'assurer que les lignes prennent toute la largeur */
		tbody {
			width: 100%;
			
			.table-row {
				width: 100%;
			}
		}
	}
}

/* États vides (inchangés) */
.table-empty-state,
.table-loading-state {
	display: flex;
	flex-direction: column;
	align-items: center;
	justify-content: center;
	padding: 60px 20px;
	color: var(--color-text-maxcontrast);
	
	.icon-loading {
		width: 32px;
		height: 32px;
		margin-bottom: 16px;
	}
}

/* Responsive design */
@media (max-width: 768px) {
	.board-table-container {
		max-height: none;
	}
	
	.table-header-single {
		display: none; // Cache l'en-tête sur mobile
	}
	
	.table-body {
		.board-table-single-column {
			display: block;
			
			tbody {
				display: block;
			}
		}
	}
}

/* Scrollbar personnalisée */
.table-body::-webkit-scrollbar {
	width: 8px;
}

.table-body::-webkit-scrollbar-track {
	background: var(--color-background-dark);
}

.table-body::-webkit-scrollbar-thumb {
	background: var(--color-border-dark);
	border-radius: 4px;
}

.table-body::-webkit-scrollbar-thumb:hover {
	background: var(--color-text-maxcontrast);
}

/* Styles pour l'en-tête avec actions */
.table-header-with-actions {
	display: flex;
	justify-content: space-between;
	align-items: center;
	padding: 16px 20px;
	background-color: var(--color-main-background);
	border-bottom: 2px solid var(--color-border);
	
	.header-title {
		font-weight: 600;
		color: var(--color-text-lighter);
		font-size: 16px;
		
		.task-count {
			color: var(--color-text-maxcontrast);
			font-size: 14px;
		}
	}
}

/* Section d'ajout de tâche */
.add-task-section {
	padding: 16px 20px;
	background-color: var(--color-background-hover);
	border-bottom: 1px solid var(--color-border);
}

.add-task-form {
	.task-form {
		display: flex;
		gap: 12px;
		align-items: flex-start;
	}
	
	.task-title-input {
		flex: 1;
		padding: 12px 16px;
		border: 2px solid var(--color-border);
		border-radius: var(--border-radius);
		font-size: 14px;
		background: var(--color-main-background);
		
		&:focus {
			border-color: var(--color-primary-element);
			outline: none;
		}
	}
	
	.form-actions {
		display: flex;
		gap: 8px;
		flex-shrink: 0;
	}
}

/* État vide amélioré */
.table-empty-state {
	padding: 60px 20px;
	text-align: center;
	
	:deep(.empty-content) {
		margin: 0 auto;
	}
}

/* Responsive */
@media (max-width: 768px) {
	.table-header-with-actions {
		padding: 12px 16px;
		flex-direction: column;
		gap: 12px;
		align-items: stretch;
		
		.header-title {
			text-align: center;
		}
	}
	
	.add-task-section {
		padding: 12px 16px;
	}
	
	.add-task-form .task-form {
		flex-direction: column;
		gap: 12px;
	}
}
</style>