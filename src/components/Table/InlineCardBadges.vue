<template>
	<div v-if="card" class="inline-badges-compact">
		<!-- Ligne unique avec tous les éléments -->
		<div class="single-line">
			<!-- Card ID -->
			<div class="card-id">
				<span class="card-id-badge">{{ card.id }}</span>
			</div>

			<!-- Titre de la carte -->
			<div class="card-title" :title="displayTitle">
				{{ displayTitle }}
			</div>

			<!-- Badges principaux -->
			<div class="badges-group">
				<!-- Due Date -->
				<div v-if="card.duedate || card.done" class="badge-item">
					<DueDate :card="card" class="compact-due" />
				</div>

				<!-- Commentaires -->
				<div v-if="card.commentsCount > 0"
					:title="commentsHint"
					class="badge-item"
					@click.stop="openComments">
					<CommentUnreadIcon v-if="card.commentsUnread > 0" :size="14" />
					<CommentIcon v-else :size="14" />
					<span class="badge-count">{{ card.commentsCount }}</span>
				</div>

				<!-- Checklist -->
				<div v-if="card.description && checkListCount > 0" class="badge-item" :title="t('task_deck', 'Todo items')">
					<CheckmarkIcon :size="14" />
					<span class="badge-count">{{ checkListCheckedCount }}/{{ checkListCount }}</span>
				</div>

				<!-- Description (sans checklist) -->
				<div v-else-if="card.description && card.description.trim() && checkListCount == 0" class="badge-item">
					<TextIcon :size="14" />
				</div>

				<!-- Pièces jointes -->
				<div v-if="card.attachmentCount > 0" class="badge-item">
					<AttachmentIcon :size="14" />
					<span class="badge-count">{{ card.attachmentCount }}</span>
				</div>
			</div>

			<!-- Labels (2 premiers) -->
			<div v-if="hasLabels" class="labels-group">
				<div v-for="(label, index) in firstTwoLabels"
					:key="label.id"
					:style="labelStyle(label)"
					class="compact-label"
					:title="label.title"
					@click.stop="applyLabelFilter(label)">
					{{ label.title }}
				</div>
				<div v-if="card.labels.length > 2" class="more-labels" :title="otherLabels">
					+{{ card.labels.length - 2 }}
				</div>
			</div>

			<!-- MODIFICATION : Un seul avatar avec nom -->
			<div v-if="hasAssignedUsers" class="avatars-group-single">
				<NcAvatar 
					:key="firstAssignedUser.participant.uid"
					:user="firstAssignedUser.participant.uid"
					:display-name="firstAssignedUser.participant.displayname"
					:size="20"
					:disable-menu="true"
					class="compact-avatar" />
				<span class="assigned-name" :title="firstAssignedUser.participant.displayname">
					{{ displayName }}
				</span>
				<div v-if="card.assignedUsers.length > 1" class="more-users" :title="otherAvatars">
					+{{ card.assignedUsers.length - 1 }}
				</div>
			</div>

			<!-- Menu (bouton) -->
			<div class="menu-group">
				<CardMenu 
					v-if="showMenu"
					:card="card"
					class="compact-menu"
					@edit-title="$emit('edit-title')" />
			</div>
		</div>
	</div>
</template>

<script>
import NcAvatar from '@nextcloud/vue/dist/Components/NcAvatar.js'
import CardId from '../cards/badges/CardId.vue'
import TextIcon from 'vue-material-design-icons/Text.vue'
import AttachmentIcon from 'vue-material-design-icons/Paperclip.vue'
import CheckmarkIcon from 'vue-material-design-icons/CheckboxMarked.vue'
import CommentIcon from 'vue-material-design-icons/CommentOutline.vue'
import CommentUnreadIcon from 'vue-material-design-icons/CommentAccountOutline.vue'
import DueDate from '../cards/badges/DueDate.vue'
import CardMenu from '../cards/CardMenu.vue'
import Color from '../../mixins/color.js'
import labelStyle from '../../mixins/labelStyle.js'

export default {
	name: 'InlineCardBadges',
	components: {
		NcAvatar,
		CardId,
		TextIcon,
		AttachmentIcon,
		CheckmarkIcon,
		CommentIcon,
		CommentUnreadIcon,
		DueDate,
		CardMenu,
	},
	mixins: [Color, labelStyle],
	props: {
		card: {
			type: Object,
			default: null,
		},
		showMenu: {
			type: Boolean,
			default: true,
		},
	},
	computed: {
		displayTitle() {
			const reference = this.card?.referenceData
			return reference ? reference.openGraphObject.name : this.card.title
		},
		checkListCount() {
			return (this.card.description.match(/^\s*([*+-]|(\d\.))\s+\[\s*(\s|x)\s*\](.*)$/gim) || []).length
		},
		checkListCheckedCount() {
			return (this.card.description.match(/^\s*([*+-]|(\d\.))\s+\[\s*x\s*\](.*)$/gim) || []).length
		},
		commentsHint() {
			if (this.card.commentsUnread > 0) {
				return t('task_deck', '{count} comments, {unread} unread', {
					count: this.card.commentsCount,
					unread: this.card.commentsUnread,
				})
			}
			return null
		},
		idBadge() {
			return this.$store.getters.config('cardIdBadge')
		},
		hasLabels() {
			return this.card.labels && this.card.labels.length > 0
		},
		firstTwoLabels() {
			return this.card.labels.slice(0, 2)
		},
		otherLabels() {
			return this.card.labels.slice(2).map(label => label.title).join(', ')
		},
		hasAssignedUsers() {
			return this.card.assignedUsers && this.card.assignedUsers.length > 0
		},
		// NOUVEAU : Premier utilisateur assigné
		firstAssignedUser() {
			return this.card.assignedUsers[0]
		},
		// NOUVEAU : Nom affiché (version courte)
		displayName() {
			if (!this.firstAssignedUser) return ''
			const fullName = this.firstAssignedUser.participant.displayname
			// Prendre le prénom seulement ou les 8 premiers caractères
			const parts = fullName.split(' ')
			return parts[0].length > 8 ? parts[0].substring(0, 8) + '...' : parts[0]
		},
		// NOUVEAU : Autres utilisateurs pour le tooltip
		otherAvatars() {
			if (this.card.assignedUsers.length <= 1) return ''
			const others = this.card.assignedUsers.slice(1).map(user => user.participant.displayname)
			return t('task_deck', 'Also assigned to: {users}', { 
				users: others.join(', ') 
			})
		},
	},
	methods: {
		openComments() {
			const boardId = this.card && this.card.boardId ? this.card.boardId : this.$route.params.id
			this.$router.push({ name: 'card', params: { id: boardId, cardId: this.card.id, tabId: 'comments' } })
		},
		applyLabelFilter(label) {
			this.$store.dispatch('toggleFilter', { tags: [label.id] })
		},
	},
}
</script>

<style lang="scss" scoped>
.inline-badges-compact {
	width: 100%;
	min-height: 44px;
	display: flex;
	align-items: center;
	padding: 0 16px;
}

.single-line {
	width: 100%;
	display: flex;
	align-items: center;
	gap: 12px;
	flex-wrap: nowrap;
	justify-content: flex-start;
	min-height: 44px;
}

/* Card ID */
.card-id {
	flex-shrink: 0;
	width: 60px;

	.card-id-badge {
		font-size: 11px;
		color: var(--color-text-maxcontrast);
		background: var(--color-background-dark);
		padding: 4px 8px;
		border-radius: 8px;
		line-height: 1;
		display: inline-block;
	}
}

/* Titre de la carte */
.card-title {
	flex: 0 1 auto;
	min-width: 200px;
	max-width: 400px;
	font-weight: 500;
	white-space: nowrap;
	overflow: hidden;
	text-overflow: ellipsis;
	padding: 6px 0;
	line-height: 1.3;
}

/* Badges */
.badges-group {
	display: flex;
	align-items: center;
	gap: 8px;
	flex-shrink: 0;
	flex-wrap: nowrap;

	.badge-item {
		display: flex;
		align-items: center;
		gap: 4px;
		color: var(--color-text-maxcontrast);
		font-size: 12px;
		line-height: 1;
		padding: 4px 8px;
		background: var(--color-background-dark);
		border-radius: 12px;
		cursor: pointer;
		white-space: nowrap;
		height: 24px;
		flex-shrink: 0;

		&:hover {
			background: var(--color-background-darker);
		}

		.badge-count {
			font-size: 11px;
			font-weight: 600;
		}
	}
}

/* Labels */
.labels-group {
	display: flex;
	align-items: center;
	gap: 6px;
	flex-shrink: 0;
	flex-wrap: nowrap;

	.compact-label {
		font-size: 11px;
		font-weight: 500;
		padding: 4px 8px;
		border-radius: 10px;
		white-space: nowrap;
		overflow: hidden;
		text-overflow: ellipsis;
		max-width: 100px;
		min-width: 40px;
		cursor: pointer;
		line-height: 1.2;
		height: 24px;
		display: flex;
		align-items: center;
		flex-shrink: 0;

		&:hover {
			opacity: 0.8;
		}
	}

	.more-labels {
		font-size: 10px;
		color: var(--color-text-maxcontrast);
		background: var(--color-background-dark);
		padding: 4px 6px;
		border-radius: 8px;
		cursor: help;
		height: 24px;
		display: flex;
		align-items: center;
		flex-shrink: 0;
	}
}

/* NOUVEAU : Groupe avatar unique avec nom */
.avatars-group-single {
	display: flex;
	align-items: center;
	gap: 6px;
	flex-shrink: 0;

	.compact-avatar {
		border: 1px solid var(--color-border);
		height: 24px;
		width: 24px;
		flex-shrink: 0;
	}

	.assigned-name {
		font-size: 12px;
		color: var(--color-text-maxcontrast);
		white-space: nowrap;
		max-width: 80px;
		overflow: hidden;
		text-overflow: ellipsis;
		font-weight: 500;
	}

	.more-users {
		font-size: 10px;
		color: var(--color-text-maxcontrast);
		background: var(--color-background-dark);
		padding: 4px 6px;
		border-radius: 8px;
		cursor: help;
		height: 24px;
		display: flex;
		align-items: center;
		flex-shrink: 0;
	}
}

/* Menu */
.menu-group {
	flex-shrink: 0;
	margin-left: auto;

	.compact-menu {
		:deep(.card-menu) {
			padding: 4px;

			.action-item {
				height: 32px;
				width: 32px;
				display: flex;
				align-items: center;
				justify-content: center;
			}

			button {
				height: 32px;
				width: 32px;
				min-height: 32px;
				min-width: 32px;
			}
		}
	}
}

/* Responsive */
@media (max-width: 1200px) {
	.avatars-group-single .assigned-name {
		max-width: 60px;
		font-size: 11px;
	}
}

@media (max-width: 768px) {
	.avatars-group-single {
		gap: 4px;
		
		.assigned-name {
			display: none; /* Cacher le nom sur mobile pour économiser l'espace */
		}
		
		.more-users {
			font-size: 9px;
			padding: 3px 5px;
		}
	}
}
</style>