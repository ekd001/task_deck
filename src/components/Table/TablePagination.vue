<!-- components/Table/TablePagination.vue -->
<template>
	<div class="table-pagination">
		<div class="pagination-controls">
			<!-- Bouton précédent -->
			<NcButton 
				:disabled="currentPage === 1"
				@click="goToPage(currentPage - 1)"
				type="tertiary"
				class="pagination-btn">
				<template #icon>
					<ChevronLeftIcon :size="20" />
				</template>
				{{ t('task_deck', 'Précédent') }}
			</NcButton>

			<!-- Informations de page -->
			<div class="pagination-info">
				{{ t('task_deck', 'Page {current} sur {total}', { current: currentPage, total: totalPages }) }}
			</div>

			<!-- Bouton suivant -->
			<NcButton 
				:disabled="currentPage === totalPages"
				@click="goToPage(currentPage + 1)"
				type="tertiary"
				class="pagination-btn">
				{{ t('task_deck', 'Suivant') }}
				<template #icon>
					<ChevronRightIcon :size="20" />
				</template>
			</NcButton>
		</div>

		<!-- Sélecteur de page rapide -->
		<div v-if="totalPages > 1" class="page-jump">
			<label for="page-select">{{ t('task_deck', 'Aller à:') }}</label>
			<select id="page-select" :value="currentPage" @change="onPageSelect($event.target.value)">
				<option v-for="page in totalPages" :key="page" :value="page">
					{{ page }}
				</option>
			</select>
		</div>
	</div>
</template>

<script>
import { NcButton } from '@nextcloud/vue'
import ChevronLeftIcon from 'vue-material-design-icons/ChevronLeft.vue'
import ChevronRightIcon from 'vue-material-design-icons/ChevronRight.vue'

export default {
	name: 'TablePagination',
	components: {
		NcButton,
		ChevronLeftIcon,
		ChevronRightIcon,
	},
	props: {
		currentPage: {
			type: Number,
			required: true,
			default: 1,
		},
		totalPages: {
			type: Number,
			required: true,
			default: 1,
		},
	},
	methods: {
		goToPage(page) {
			if (page >= 1 && page <= this.totalPages) {
				this.$emit('page-change', page)
			}
		},
		onPageSelect(page) {
			this.goToPage(parseInt(page))
		},
	},
}
</script>

<style lang="scss" scoped>
.table-pagination {
	display: flex;
	justify-content: space-between;
	align-items: center;
	padding: 16px 20px;
	border-top: 1px solid var(--color-border);
	background-color: var(--color-main-background);
	gap: 16px;

	.pagination-controls {
		display: flex;
		align-items: center;
		gap: 12px;
	}

	.pagination-info {
		font-size: 14px;
		color: var(--color-text-maxcontrast);
		font-weight: 500;
		min-width: 120px;
		text-align: center;
	}

	.page-jump {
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

@media (max-width: 768px) {
	.table-pagination {
		flex-direction: column;
		gap: 12px;
		padding: 12px 16px;

		.pagination-controls {
			width: 100%;
			justify-content: space-between;
		}

		.pagination-info {
			min-width: auto;
		}
	}
}
</style>