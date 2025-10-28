<template>
	<AttachmentDragAndDrop :card-id="cardId" class="drop-upload--sidebar">
		<!-- Boutons Upload et Share -->
		<div v-if="!isReadOnly" class="button-group">
			<NcButton class="icon-upload" @click="uploadNewFile()">
				{{ t('task_deck', 'Upload new files') }}
			</NcButton>
			<NcButton class="icon-folder" @click="shareFromFiles()">
				{{ t('task_deck', 'Share from Files') }}
			</NcButton>
		</div>

		<!-- Input caché pour upload -->
		<input ref="filesAttachment"
			type="file"
			style="display: none;"
			multiple
			@change="handleUploadFile">

		<ul class="attachment-list">
			<!-- Upload en cours -->
			<li v-for="attachment in uploadQueue" :key="attachment.name" class="attachment">
				<a class="fileicon" :style="mimetypeForAttachment()" />
				<div class="details">
					<a>
						<div class="filename">
							<span>{{ attachmentBasename(attachment) }}</span>
							<span class="extension">.{{ attachmentExtension(attachment) }}</span>
						</div>
						<progress :value="attachment.progress" max="100" />
					</a>
				</div>
			</li>

			<!-- Attachments existants -->
			<li v-for="attachment in attachments"
				:key="attachment.id"
				class="attachment"
				:class="{ 'attachment--deleted': attachment.deletedAt > 0 }">

				<!-- 🧩 Icône / Preview -->
				<a class="fileicon"
					:href="internalLink(attachment)"
					:style="mimetypeForAttachment(attachment)"
					@click.prevent="showViewer(attachment)" />

				<div class="details">
					<a :href="internalLink(attachment)" @click.prevent="showViewer(attachment)">
						<div class="filename">
							<span>{{ attachmentBasename(attachment) }}</span>
							<span class="extension">.{{ attachmentExtension(attachment) }}</span>
						</div>

						<!-- Infos si attachment actif -->
						<div v-if="attachment.deletedAt === 0">
							<span class="filesize">{{ formattedFileSize(getFileSize(attachment)) }}</span>
							<span class="filedate">{{ relativeDate(attachment.createdAt*1000) }}</span>
							<span class="filedate">{{ getCreatorName(attachment) }}</span>
						</div>

						<!-- Infos si attachment supprimé ou en attente -->
						<div v-else>
							<span class="attachment--info">{{ t('task_deck', 'Pending share') }}</span>
						</div>
					</a>
				</div>

				<!-- Actions : sélectionner attachment -->
				<NcActions v-if="selectable">
					<NcActionButton icon="icon-confirm" @click="$emit('select-attachment', attachment)">
						{{ t('task_deck', 'Add this attachment') }}
					</NcActionButton>
				</NcActions>

				<!-- Actions : supprimer / télécharger / montrer -->
				<NcActions v-if="removable && !isReadOnly" :force-menu="true">
					<NcActionLink v-if="hasFileId(attachment)" icon="icon-folder" :href="internalLink(attachment)">
						{{ t('task_deck', 'Show in Files') }}
					</NcActionLink>
					<NcActionLink v-if="hasFileId(attachment)"
						icon="icon-download"
						:href="downloadLink(attachment)"
						download>
						{{ t('task_deck', 'Download') }}
					</NcActionLink>
					<!-- <NcActionButton v-if="hasFileId(attachment) && !isReadOnly" icon="icon-delete" @click="unshareAttachment(attachment)">
						{{ t('task_deck', 'Remove attachment') }}
					</NcActionButton>-->

					<NcActionButton v-if="!hasFileId(attachment) && attachment.deletedAt === 0" icon="icon-delete" @click="$emit('delete-attachment', attachment)">
						{{ t('task_deck', 'Delete Attachment') }}
					</NcActionButton>
					<!-- <NcActionButton v-else-if="!hasFileId(attachment)" icon="icon-history" @click="$emit('restore-attachment', attachment)">
						{{ t('task_deck', 'Restore Attachment') }}
					</NcActionButton>-->
				</NcActions>
			</li>
		</ul>
	</AttachmentDragAndDrop>
</template>

<script>
import axios from '@nextcloud/axios'
import { NcActions, NcActionButton, NcActionLink, NcButton } from '@nextcloud/vue'
import AttachmentDragAndDrop from '../AttachmentDragAndDrop.vue'
import relativeDate from '../../mixins/relativeDate.js'
import { formatFileSize } from '@nextcloud/files'
import { getCurrentUser } from '@nextcloud/auth'
import { generateUrl, generateOcsUrl, generateRemoteUrl } from '@nextcloud/router'
import { mapState, mapActions } from 'vuex'
import { loadState } from '@nextcloud/initial-state'
import attachmentUpload from '../../mixins/attachmentUpload.js'
import { getFilePickerBuilder } from '@nextcloud/dialogs'

const maxUploadSizeState = loadState('task_deck', 'maxUploadSize', -1)
const picker = getFilePickerBuilder(t('task_deck', 'File to share'))
	.setMultiSelect(false)
	.setType(1)
	.allowDirectories()
	.build()

export default {
	name: 'AttachmentList',
	components: { NcActions, NcActionButton, NcActionLink, NcButton, AttachmentDragAndDrop },
	mixins: [relativeDate, attachmentUpload],

	props: {
		cardId: { type: Number, required: true },
		selectable: { type: Boolean, required: false },
		removable: { type: Boolean, required: false },
	},

	data() {
		return {
			modalShow: false,
			file: '',
			overwriteAttachment: null,
			isDraggingOver: false,
			maxUploadSize: maxUploadSizeState,
		}
	},

	computed: {
		attachments() {
			return [...this.$store.getters.attachmentsByCard(this.cardId)]
				.filter(a => a.deletedAt >= 0)
				.sort((a, b) => b.id - a.id)
		},
		isReadOnly() {
			return !this.$store.getters.canEdit
		}
	},

	watch: {
		cardId: { immediate: true, handler() { this.fetchAttachments(this.cardId) } }
	},

	methods: {
		...mapActions(['fetchAttachments']),

		hasFileId(attachment) {
			return attachment.type === 'file' && attachment.extendedData?.fileid
		},

		getFileSize(attachment) {
			if (attachment.type === 'file') return attachment.extendedData?.filesize || 0
			if (attachment.type === 'share') {
				const share = JSON.parse(attachment.data)
				return share.filesize || 0
			}
			return 0
		},

		getCreatorName(attachment) {
			if (attachment.type === 'file') return attachment.extendedData?.attachmentCreator?.displayName || ''
			if (attachment.type === 'share') {
				const share = JSON.parse(attachment.data)
				return share.displayname_owner || ''
			}
			return ''
		},

		// 🆕 Meilleur affichage du nom pour les "share"
		attachmentBasename(attachment) {
			if (attachment.type === 'file') return attachment.extendedData?.info?.filename ?? attachment.data
			if (attachment.type === 'share') {
				const share = JSON.parse(attachment.data)
				return share.item_source_name || (share.path ? share.path.split('/').pop().replace(/\.[^/.]+$/, '') : 'Shared file')
			}
			return 'Unknown'
		},

		attachmentExtension(attachment) {
			if (attachment.type === 'file') return attachment.extendedData?.info?.extension ?? ''
			if (attachment.type === 'share') {
				const share = JSON.parse(attachment.data)
				const parts = share.path?.split('.') || []
				return parts.length > 1 ? parts.pop() : ''
			}
			return ''
		},

		// 🆕 Icône adaptée pour les shares
		mimetypeForAttachment(attachment) {
			if (!attachment) return {}
			if (attachment.type === 'file') {
				const url = attachment.extendedData.hasPreview
					? this.attachmentPreview(attachment)
					: OC.MimeType.getIconUrl(attachment.extendedData.mimetype)
				return { 'background-image': `url("${url}")` }
			}
			if (attachment.type === 'share') {
				const share = JSON.parse(attachment.data)
				const mimeIcon = OC.MimeType.getIconUrl(share.mimetype || 'application/octet-stream')
				return { 'background-image': `url("${mimeIcon}")` }
			}
			return {}
		},

		attachmentPreview(attachment) {
			if (attachment.type === 'file' && attachment.extendedData.fileid)
				return generateUrl(`/core/preview?fileId=${attachment.extendedData.fileid}&x=64&y=64`)
			return null
		},

		internalLink(attachment) {
			if (attachment.type === 'file') return generateUrl('/f/' + attachment.extendedData.fileid)
			if (attachment.type === 'share') {
				const share = JSON.parse(attachment.data)
				return share.url
			}
			return '#'
		},

		downloadLink(attachment) {
			if (attachment.type === 'file') return generateRemoteUrl(`dav/files/${getCurrentUser().uid}/${attachment.extendedData.path}`)
			if (attachment.type === 'share') return JSON.parse(attachment.data).url
			return '#'
		},

		formattedFileSize(size) { return formatFileSize(size) },

		handleUploadFile(event) {
			const files = event.target.files ?? []
			for (const file of files) this.onLocalAttachmentSelected(file, 'file')
			event.target.value = ''
		},

		uploadNewFile() { this.$refs.filesAttachment.click() },

		async shareFromFiles() {
			try {
				const path = await picker.pick()
				if (!path.startsWith('/')) throw new Error(t('files', 'Invalid path selected'))

				const shareResp = await axios.post(generateOcsUrl('apps/files_sharing/api/v1/shares'), {
					path,
					shareType: 3,
					shareWith: null,
				}, { headers: {'OCS-APIRequest': 'true', requesttoken: OC.requestToken }, withCredentials: true })

				const share = shareResp.data.ocs.data
				console.log('Partage créé :', share)

				await axios.post(generateUrl(`apps/task_deck/cards/${this.cardId}/attachment`), {
					type: 'share',
					data: share
				}, { headers: {'OCS-APIRequest': 'true', requesttoken: OC.requestToken}, withCredentials: true })

				this.fetchAttachments(this.cardId)

			} catch (err) {
				console.error('Erreur lors du partage depuis Files :', err)
			}
		},

		unshareAttachment(attachment) {
			this.$store.dispatch('unshareAttachment', attachment)
		},

		// 🆕 Ouverture correcte selon le type
		showViewer(attachment) {
			if (this.hasFileId(attachment) && window.OCA.Viewer.availableHandlers.map(h=>h.mimes).flat().includes(attachment.extendedData.mimetype)) {
				window.OCA.Viewer.open({ path: attachment.extendedData.path })
				return
			}
			if (attachment.type === 'share') {
				const share = JSON.parse(attachment.data)
				window.open(share.url, '_blank')
				return
			}
			if (this.hasFileId(attachment)) {
				window.location = generateUrl('/f/' + attachment.extendedData.fileid)
				return
			}
			window.location = generateUrl(`/apps/task_deck/cards/${attachment.cardId}/attachment/${attachment.id}`)
		},
	}
}
</script>

<style lang="scss" scoped>
.drop-upload--sidebar { min-height:100%; }

.button-group {
	display:flex; gap:calc(var(--default-grid-baseline)*3);
	.icon-upload, .icon-folder {
		padding-left: var(--default-clickable-area);
		background-position: 16px center;
		flex-grow:1;
		height: var(--default-clickable-area);
		margin-bottom:12px;
		text-align:left;
	}
}

.attachment-list {
	li.attachment { display:flex; padding:3px; min-height:var(--default-clickable-area);
		&.deleted { opacity:.5 }
		.fileicon { display:inline-block; width:32px; height:32px; background-size:contain }
		.details { flex-grow:1; flex-shrink:1; min-width:0; flex-basis:50%; line-height:110%; padding:2px }
		.filename { width:70%; display:flex; .extension{opacity:.7} }
		.filesize, .filedate, .attachment--info { font-size:90%; color:var(--color-text-maxcontrast) }
		progress { margin-top:3px }
	}
}
</style>
