<!--
SPDX-FileCopyrightText: 2025 Nextcloud GmbH and Nextcloud contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<NcSettingsSection id="context_chat" :name="t('context_chat', 'Context Chat')">
		<h3>{{ t('context_chat', 'Indexing Status') }}</h3>
		<NcNoteCard v-if="stats.initial_indexing_complete"
			:title="(new Date(Number(stats.intial_indexing_completed_at) * 1000)).toLocaleString()"
			show-alert
			type="success">
			{{ t('context_chat', 'The initial indexing run finished {date}.', {date: showDate(stats.intial_indexing_completed_at)}) }}
		</NcNoteCard>
		<NcNoteCard v-else type="warning">
			{{ t('context_chat', 'The initial indexing is still running.') }}
		</NcNoteCard>
		<NcNoteCard v-if="stats.backend_available" show-alert type="success">
			{{ t('context_chat', 'The Context Chat Backend app is installed and responsive.') }}
		</NcNoteCard>
		<NcNoteCard v-else type="warning">
			{{ t('context_chat', 'The Context Chat Backend app is not installed or not responding.') }}
		</NcNoteCard>
		<NcNoteCard
			v-if="stats.initial_indexing_complete && stats.eligible_files_count > stats.vectordb_document_counts['files__default'] * 1.2"
			type="warning">
			{{
				t('context_chat', 'Less files were indexed than expected. Only {percent}% files out of {eligibleCount} are in the VectorDB.', {
					percent: Math.round((stats.vectordb_document_counts['files__default'] / stats.eligible_files_count) * 100),
					eligibleCount: stats.eligible_files_count
				})
			}}
		</NcNoteCard>
		<table>
			<thead>
				<tr>
					<th>{{ t('context_chat', 'Content provider') }}</th>
					<th>{{ t('context_chat', 'Queued documents including updates') }}</th>
					<th>{{ t('context_chat', 'Locked documents in queue') }}</th>
					<th>{{ t('context_chat', 'Documents in vector database') }}</th>
				</tr>
			</thead>
			<tr v-for="(count, providerId) in stats.queued_documents_counts" :key="providerId">
				<td>{{ providerId }}</td>
				<td>
					{{ count }}
					<template v-if="providerId === 'files__default'">
						{{ n('context_chat', '({count} new file)', '({count} new files)', stats.queued_new_files_count,
							{count: stats.queued_new_files_count}) }}
					</template>
				</td>
				<td>
					{{ stats.queued_documents_locked_counts[providerId] }}
				</td>
				<td>
					{{
						stats.backend_available
							? stats.vectordb_document_counts[providerId]
							: t('context_chat', 'CC Backend unavailable')
					}}
				</td>
			</tr>
		</table>
		<p>&nbsp;</p>
		<p>{{ t('context_chat', 'Eligible files for indexing: {count}', {count: stats.eligible_files_count}) }}</p>
		<p>{{ t('context_chat', 'Queued content update actions: {count}', {count: stats.queued_actions_count}) }}</p>
		<p>{{ t('context_chat', 'Locked queue content update actions: {count}', {count: stats.queued_actions_locked_count}) }}</p>
		<p>{{ t('context_chat', 'Queued file system events: {count}', {count: stats.queued_fs_events_count}) }}</p>
		<h3>{{ t('context_chat', 'Indexing errors') }}</h3>
		<p v-if="indexErrors === null">
			{{ t('context_chat', 'Loading indexing errors…') }}
		</p>
		<p v-else-if="indexErrors.length === 0">
			{{ t('context_chat', 'No indexing errors recorded.') }}
		</p>
		<table v-else>
			<thead>
				<tr>
					<th>{{ t('context_chat', 'File') }}</th>
					<th>{{ t('context_chat', 'Error') }}</th>
					<th>{{ t('context_chat', 'Date') }}</th>
					<th>{{ t('context_chat', 'Actions') }}</th>
				</tr>
			</thead>
			<tr v-for="indexError in indexErrors" :key="indexError.id">
				<td>{{ indexError.title || t('context_chat', 'File {fileId}', { fileId: indexError.fileId }) }}</td>
				<td>{{ indexError.error }}</td>
				<td>{{ showDate(indexError.createdAt) }}</td>
				<td>
					<div class="horizontal-flex">
						<NcButton :disabled="indexError.busy" @click="retryIndexError(indexError)">
							{{ t('context_chat', 'Retry') }}
						</NcButton>
						<NcButton :disabled="indexError.busy" @click="dismissIndexError(indexError)">
							{{ t('context_chat', 'Dismiss') }}
						</NcButton>
					</div>
				</td>
			</tr>
		</table>
		<p v-if="indexErrors !== null && indexErrorTotal > indexErrors.length">
			{{ t('context_chat', 'Showing the {count} most recent errors out of {total}.', { count: indexErrors.length, total: indexErrorTotal }) }}
			<NcButton :disabled="indexErrorsLoading" @click="loadIndexErrors(indexErrors.length)">
				{{ t('context_chat', 'Show older errors') }}
			</NcButton>
		</p>
		<h3>{{ t('context_chat', 'Locked queue items') }}</h3>
		<p v-if="lockedItems === null">
			{{ t('context_chat', 'Loading locked items…') }}
		</p>
		<p v-else-if="lockedItemsList.length === 0">
			{{ t('context_chat', 'No queue items are locked.') }}
		</p>
		<template v-else>
			<table>
				<thead>
					<tr>
						<th>{{ t('context_chat', 'Queue') }}</th>
						<th>{{ t('context_chat', 'Item') }}</th>
						<th>{{ t('context_chat', 'Locked since') }}</th>
						<th>{{ t('context_chat', 'Actions') }}</th>
					</tr>
				</thead>
				<tr v-for="lockedItem in lockedItemsList" :key="lockedItem.queue + '-' + lockedItem.id">
					<td>{{ lockedItem.queueLabel }}</td>
					<td>{{ lockedItem.label }}</td>
					<td>{{ showDate(lockedItem.lockedAt) }}</td>
					<td>
						<NcButton :disabled="lockedItemsBusy" @click="unlockLockedItem(lockedItem)">
							{{ t('context_chat', 'Unlock') }}
						</NcButton>
					</td>
				</tr>
			</table>
			<p>
				<NcButton :disabled="lockedItemsBusy" @click="unlockAllItems">
					{{ t('context_chat', 'Unlock all') }}
				</NcButton>
			</p>
		</template>
		<p>&nbsp;</p>
		<h3>{{ t('context_chat', 'Download Logs') }}</h3>
		<div class="horizontal-flex">
			<NcButton :href="downloadURLNextcloudLogs">
				{{ t('context_chat', 'Download the PHP App logs') }}
			</NcButton>
			<NcButton :href="downloadURLDockerLogs">
				{{ t('context_chat', 'Download the Ex-App Backend logs') }}
			</NcButton>
		</div>
		<p>&nbsp;</p>
		<p>
			<a href="https://docs.nextcloud.com/server/latest/admin_manual/ai/app_context_chat.html">{{
				t('context_chat', 'Official documentation')
			}}</a>
		</p>
	</NcSettingsSection>
</template>

<script>
import { loadState } from '@nextcloud/initial-state'
import { generateOcsUrl, generateUrl } from '@nextcloud/router'
import axios from '@nextcloud/axios'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSettingsSection from '@nextcloud/vue/components/NcSettingsSection'
import humanizeDuration from 'humanize-duration'

const MAX_RELATIVE_DATE = 1000 * 60 * 60 * 24 * 7 // one week

export default {
	name: 'ViewAdmin',
	components: { NcSettingsSection, NcNoteCard, NcButton },

	data() {
		return {
			stats: {},
			indexErrors: null,
			indexErrorTotal: 0,
			indexErrorsLoading: false,
			lockedItems: null,
			lockedItemsBusy: false,
			downloadURLNextcloudLogs: generateUrl('/apps/context_chat/download-logs-nextcloud'),
			downloadURLDockerLogs: generateUrl('/apps/app_api/proxy/context_chat_backend/downloadLogs'),
		}
	},

	computed: {
		lockedItemsList() {
			if (this.lockedItems === null) {
				return []
			}
			const rows = []
			for (const file of this.lockedItems.files ?? []) {
				rows.push({
					queue: 'files',
					queueLabel: this.t('context_chat', 'Files'),
					label: this.t('context_chat', 'File {fileId}', { fileId: file.fileId }),
					id: file.id,
					lockedAt: file.lockedAt,
					providerKey: 'files__default',
				})
			}
			for (const item of this.lockedItems.contentItems ?? []) {
				rows.push({
					queue: 'contentItems',
					queueLabel: item.providerKey,
					label: item.title || item.itemId,
					id: item.id,
					lockedAt: item.lockedAt,
					providerKey: item.providerKey,
				})
			}
			for (const action of this.lockedItems.actions ?? []) {
				rows.push({
					queue: 'actions',
					queueLabel: this.t('context_chat', 'Actions'),
					label: action.type,
					id: action.id,
					lockedAt: action.lockedAt,
					providerKey: null,
				})
			}
			return rows
		},
	},

	watch: {
		error(error) {
			if (!error) return
			OC.Notification.showTemporary(error)
		},
	},
	async created() {
		this.stats = loadState('context_chat', 'stats')
		await this.loadIndexErrors()
		await this.loadLockedItems()
	},

	methods: {
		async loadIndexErrors(offset = 0) {
			this.indexErrorsLoading = true
			try {
				const response = await axios.get(generateOcsUrl('apps/context_chat/index-errors', { limit: 50, offset }))
				const errors = response.data.ocs.data.errors
				this.indexErrors = offset === 0 || this.indexErrors === null ? errors : this.indexErrors.concat(errors)
				this.indexErrorTotal = response.data.ocs.data.total
			} catch (e) {
				if (this.indexErrors === null) {
					this.indexErrors = []
				}
				OC.Notification.showTemporary(t('context_chat', 'Could not load indexing errors'))
			} finally {
				this.indexErrorsLoading = false
			}
		},
		async refreshIndexErrors() {
			try {
				const response = await axios.get(generateOcsUrl('apps/context_chat/index-errors', { limit: Math.max(this.indexErrors.length, 1), offset: 0 }))
				this.indexErrors = response.data.ocs.data.errors
				this.indexErrorTotal = response.data.ocs.data.total
			} catch (e) {
				OC.Notification.showTemporary(t('context_chat', 'Could not load indexing errors'))
			}
		},
		async retryIndexError(indexError) {
			indexError.busy = true
			try {
				await axios.post(generateOcsUrl(`apps/context_chat/index-errors/${indexError.id}/retry`))
				await this.refreshIndexErrors()
			} catch (e) {
				OC.Notification.showTemporary(t('context_chat', 'Could not retry indexing for this file'))
			} finally {
				indexError.busy = false
			}
		},
		async dismissIndexError(indexError) {
			indexError.busy = true
			try {
				await axios.delete(generateOcsUrl(`apps/context_chat/index-errors/${indexError.id}`))
				await this.refreshIndexErrors()
			} catch (e) {
				OC.Notification.showTemporary(t('context_chat', 'Could not dismiss this indexing error'))
			} finally {
				indexError.busy = false
			}
		},
		async loadLockedItems() {
			try {
				const response = await axios.get(generateOcsUrl('apps/context_chat/queues/locked'))
				this.lockedItems = response.data.ocs.data
			} catch (e) {
				this.lockedItems = { files: [], contentItems: [], actions: [] }
				OC.Notification.showTemporary(this.t('context_chat', 'Could not load the locked queue items'))
			}
		},
		async unlockLockedItem(lockedItem) {
			this.lockedItemsBusy = true
			try {
				await axios.post(generateOcsUrl('apps/context_chat/queues/unlock'), { [lockedItem.queue]: [lockedItem.id] })
				this.decrementLockedCount(lockedItem)
				await this.loadLockedItems()
			} finally {
				this.lockedItemsBusy = false
			}
		},
		async unlockAllItems() {
			this.lockedItemsBusy = true
			try {
				await axios.post(generateOcsUrl('apps/context_chat/queues/unlock-all'))
				if (this.stats.queued_documents_locked_counts) {
					for (const providerKey of Object.keys(this.stats.queued_documents_locked_counts)) {
						this.stats.queued_documents_locked_counts[providerKey] = 0
					}
				}
				this.stats.queued_actions_locked_count = 0
				await this.loadLockedItems()
			} finally {
				this.lockedItemsBusy = false
			}
		},
		decrementLockedCount(lockedItem) {
			if (lockedItem.queue === 'actions') {
				if (this.stats.queued_actions_locked_count > 0) {
					this.stats.queued_actions_locked_count--
				}
				return
			}
			const counts = this.stats.queued_documents_locked_counts
			if (counts?.[lockedItem.providerKey] > 0) {
				counts[lockedItem.providerKey]--
			}
		},
		showDate(timestamp) {
			if (!timestamp) {
				return this.t('context_chat', 'never')
			}
			const date = new Date(Number(timestamp) * 1000)
			const age = Date.now() - date
			if (age < MAX_RELATIVE_DATE) {
				const duration = humanizeDuration(age, {
					language: OC.getLanguage().split('-')[0],
					units: ['d', 'h', 'm', 's'],
					largest: 1,
					round: true,
				})
				return this.t('context_chat', '{time} ago', { time: duration })
			} else {
				return date.toLocaleDateString()
			}
		},
	},
}
</script>
<style scoped>
figure[class^='icon-'] {
	display: inline-block;
}

#context_chat {
	position: relative;
}

#context_chat table {
	border-collapse: collapse;
	width: 100%;
	border: 1px solid #ccc;
}

#context_chat th,
#context_chat td {
	border: 1px solid #ccc;
	padding: 8px;
	text-align: left;
}

#context_chat th {
	background-color: var(--color-background-dark);
}

#context_chat p a:link, #context_chat p a:visited, #context_chat p a:hover {
	text-decoration: underline;
}

.horizontal-flex {
	display: flex;
	gap: 10px;
}
</style>
