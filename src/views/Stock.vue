<template>
	<div class="gp-page gp-stock">
		<div class="gp-stock__head">
			<h2>{{ t('gestionprojets', 'Stock de pièces') }}</h2>
			<NcButton :type="tab === 'catalog' ? 'primary' : 'tertiary'" @click="tab = 'catalog'">
				{{ t('gestionprojets', 'Catalogue') }}
			</NcButton>
			<NcButton :type="tab === 'order' ? 'primary' : 'tertiary'" @click="openOrder">
				{{ t('gestionprojets', 'À commander') }}
				<span v-if="lowCount" class="gp-stock__badge">{{ lowCount }}</span>
			</NcButton>
			<span class="spacer" />
			<NcButton v-if="canManage" type="primary" @click="edit(null)">
				<template #icon>
					<PlusIcon :size="20" />
				</template>
				{{ t('gestionprojets', 'Nouvelle pièce') }}
			</NcButton>
			<NcButton :href="exportUrl">
				{{ t('gestionprojets', 'Exporter (CSV)') }}
			</NcButton>
		</div>

		<div v-if="loading" class="gp-loading">
			<NcLoadingIcon :size="32" />
		</div>
		<template v-else-if="tab === 'catalog'">
			<div class="gp-stock__tools">
				<input v-model="search" type="search" :placeholder="t('gestionprojets', 'Rechercher une pièce, une référence, un fournisseur…')">
				<span class="gp-muted">{{ n('gestionprojets', '{n} pièce', '{n} pièces', filtered.length, { n: filtered.length }) }} · {{ t('gestionprojets', 'valeur du stock : {v}', { v: money(totalValue) }) }}</span>
			</div>
			<p v-if="!items.length" class="gp-muted">
				{{ canManage ? t('gestionprojets', 'Aucune pièce : ajoutez votre première pièce au catalogue.') : t('gestionprojets', 'Le catalogue est vide.') }}
			</p>
			<table v-else class="gp-stock__table">
				<thead>
					<tr>
						<th>{{ t('gestionprojets', 'Référence') }}</th>
						<th>{{ t('gestionprojets', 'Désignation') }}</th>
						<th class="num">
							{{ t('gestionprojets', 'En stock') }}
						</th>
						<th class="num">
							{{ t('gestionprojets', 'Seuil') }}
						</th>
						<th class="num">
							{{ t('gestionprojets', 'Coût unitaire') }}
						</th>
						<th>{{ t('gestionprojets', 'Emplacement') }}</th>
						<th>{{ t('gestionprojets', 'Fournisseur') }}</th>
						<th />
					</tr>
				</thead>
				<tbody>
					<tr v-for="i in filtered" :key="i.id" :class="{ low: i.low }">
						<td>{{ i.reference }}</td>
						<td><strong>{{ i.name }}</strong></td>
						<td class="num">
							<span :class="{ 'gp-overdue': i.low }">{{ qty(i.quantity) }} {{ i.unit }}</span>
							<span v-if="i.low" class="gp-stock__lowchip">{{ t('gestionprojets', 'bas') }}</span>
						</td>
						<td class="num">
							{{ i.minQuantity !== null ? qty(i.minQuantity) : '' }}
						</td>
						<td class="num">
							{{ i.unitCost !== null ? money(i.unitCost) : '' }}
						</td>
						<td>{{ i.location }}</td>
						<td>{{ i.supplier }}</td>
						<td class="gp-stock__actions">
							<NcButton v-if="canManage" type="tertiary" @click="startMove(i, 'in')">
								{{ t('gestionprojets', 'Entrée') }}
							</NcButton>
							<NcButton type="tertiary" @click="startMove(i, 'out')">
								{{ t('gestionprojets', 'Sortie') }}
							</NcButton>
							<NcActions>
								<NcActionButton v-if="canManage" :close-after-click="true" @click="startMove(i, 'adjust')">
									{{ t('gestionprojets', 'Inventaire (quantité comptée)') }}
								</NcActionButton>
								<NcActionButton :close-after-click="true" @click="showHistory(i)">
									{{ t('gestionprojets', 'Historique') }}
								</NcActionButton>
								<NcActionButton v-if="canManage" :close-after-click="true" @click="edit(i)">
									{{ t('gestionprojets', 'Modifier') }}
								</NcActionButton>
								<NcActionButton v-if="canManage" :close-after-click="true" @click="archive(i)">
									{{ t('gestionprojets', 'Retirer du catalogue') }}
								</NcActionButton>
							</NcActions>
						</td>
					</tr>
				</tbody>
			</table>
		</template>
		<template v-else>
			<p v-if="!order.length" class="gp-muted">
				✅ {{ t('gestionprojets', 'Aucune pièce sous son seuil.') }}
			</p>
			<table v-else class="gp-stock__table">
				<thead>
					<tr>
						<th>{{ t('gestionprojets', 'Fournisseur') }}</th>
						<th>{{ t('gestionprojets', 'Référence') }}</th>
						<th>{{ t('gestionprojets', 'Désignation') }}</th>
						<th class="num">
							{{ t('gestionprojets', 'En stock') }}
						</th>
						<th class="num">
							{{ t('gestionprojets', 'Seuil') }}
						</th>
						<th class="num">
							{{ t('gestionprojets', 'À commander') }}
						</th>
					</tr>
				</thead>
				<tbody>
					<tr v-for="i in order" :key="i.id">
						<td>{{ i.supplier }}</td>
						<td>{{ i.reference }}</td>
						<td><strong>{{ i.name }}</strong></td>
						<td class="num gp-overdue">
							{{ qty(i.quantity) }} {{ i.unit }}
						</td>
						<td class="num">
							{{ qty(i.minQuantity) }}
						</td>
						<td class="num">
							<strong>{{ qty(i.suggested) }} {{ i.unit }}</strong>
						</td>
					</tr>
				</tbody>
			</table>
		</template>

		<!-- Fiche d'une pièce -->
		<NcModal v-if="form" size="normal" :name="t('gestionprojets', 'Pièce')" @close="form = null">
			<form class="gp-modal gp-stock__form" @submit.prevent="saveItem">
				<h2>{{ form.id ? t('gestionprojets', 'Modifier la pièce') : t('gestionprojets', 'Nouvelle pièce') }}</h2>
				<label>{{ t('gestionprojets', 'Désignation') }} *<input v-model="form.name" type="text" required></label>
				<div class="gp-form-row">
					<label>{{ t('gestionprojets', 'Référence') }}<input v-model="form.reference" type="text"></label>
					<label>{{ t('gestionprojets', 'Unité') }}<input v-model="form.unit" type="text" :placeholder="t('gestionprojets', 'pièce, m, L…')"></label>
				</div>
				<div class="gp-form-row">
					<label v-if="!form.id">{{ t('gestionprojets', 'Quantité en stock') }}<input v-model="form.quantity" type="text" inputmode="decimal"></label>
					<label>{{ t('gestionprojets', 'Seuil d\'alerte') }}<input v-model="form.minQuantity" type="text" inputmode="decimal"></label>
					<label>{{ t('gestionprojets', 'Coût unitaire ({c})', { c: cur }) }}<input v-model="form.unitCost" type="text" inputmode="decimal"></label>
				</div>
				<div class="gp-form-row">
					<label>{{ t('gestionprojets', 'Emplacement') }}<input v-model="form.location" type="text"></label>
					<label>{{ t('gestionprojets', 'Fournisseur') }}<input v-model="form.supplier" type="text"></label>
				</div>
				<div class="gp-modal__actions">
					<NcButton @click="form = null">
						{{ t('gestionprojets', 'Annuler') }}
					</NcButton>
					<NcButton type="primary" native-type="submit" :disabled="!form.name.trim()">
						{{ t('gestionprojets', 'Enregistrer') }}
					</NcButton>
				</div>
			</form>
		</NcModal>

		<!-- Mouvement -->
		<NcModal v-if="moveForm" size="small" :name="t('gestionprojets', 'Mouvement de stock')" @close="moveForm = null">
			<form class="gp-modal gp-stock__form" @submit.prevent="saveMove">
				<h2>{{ moveTitle }} — {{ moveForm.item.name }}</h2>
				<p class="gp-muted">
					{{ t('gestionprojets', 'En stock : {q}', { q: qty(moveForm.item.quantity) + ' ' + (moveForm.item.unit || '') }) }}
				</p>
				<label>{{ moveForm.kind === 'adjust' ? t('gestionprojets', 'Quantité comptée') : t('gestionprojets', 'Quantité') }}
					<input ref="qty" v-model="moveForm.quantity" type="text" inputmode="decimal" required>
				</label>
				<label v-if="moveForm.kind === 'in'">{{ t('gestionprojets', 'Coût unitaire d\'achat ({c})', { c: cur }) }}<input v-model="moveForm.unitCost" type="text" inputmode="decimal"></label>
				<label v-if="moveForm.kind === 'out'">{{ t('gestionprojets', 'Projet (coût imputé au projet)') }}
					<select v-model="moveForm.projectId">
						<option :value="null">{{ t('gestionprojets', 'Aucun') }}</option>
						<option v-for="p in projects" :key="p.id" :value="p.id">{{ p.name }}</option>
					</select>
				</label>
				<label>{{ t('gestionprojets', 'Commentaire') }}<input v-model="moveForm.comment" type="text"></label>
				<div class="gp-modal__actions">
					<NcButton @click="moveForm = null">
						{{ t('gestionprojets', 'Annuler') }}
					</NcButton>
					<NcButton type="primary" native-type="submit">
						{{ t('gestionprojets', 'Enregistrer') }}
					</NcButton>
				</div>
			</form>
		</NcModal>

		<!-- Historique -->
		<NcModal v-if="history" size="large" :name="t('gestionprojets', 'Historique')" @close="history = null">
			<div class="gp-modal">
				<h2>{{ t('gestionprojets', 'Historique — {name}', { name: history.item.name }) }}</h2>
				<p v-if="!history.moves.length" class="gp-muted">
					{{ t('gestionprojets', 'Aucun mouvement.') }}
				</p>
				<table v-else class="gp-stock__table">
					<tr v-for="m in history.moves" :key="m.id">
						<td>{{ formatDateTime(m.createdAt) }}</td>
						<td>{{ kindLabel(m.kind) }}</td>
						<td class="num" :class="m.quantity < 0 ? 'gp-overdue' : 'gp-stock__in'">
							{{ m.quantity > 0 ? '+' : '' }}{{ qty(m.quantity) }}
						</td>
						<td>{{ m.projectName }}</td>
						<td>{{ m.userName }}</td>
						<td class="gp-muted">
							{{ m.comment }}
						</td>
					</tr>
				</table>
			</div>
		</NcModal>
	</div>
</template>

<script>
import { NcActionButton, NcActions, NcButton, NcLoadingIcon, NcModal } from '@nextcloud/vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { generateUrl } from '@nextcloud/router'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import { api, errorMessage } from '../services/api.js'
import { store } from '../store/index.js'
import { formatMoney, formatDateTime } from '../utils/dates.js'

const emptyItem = () => ({ id: null, name: '', reference: '', unit: '', quantity: '', minQuantity: '', unitCost: '', location: '', supplier: '' })

export default {
	name: 'Stock',
	components: { NcActionButton, NcActions, NcButton, NcLoadingIcon, NcModal, PlusIcon },
	data() {
		return { loading: true, items: [], canManage: false, currency: 'EUR', search: '', tab: 'catalog', order: [], form: null, moveForm: null, history: null }
	},
	computed: {
		cur() {
			return this.currency === 'EUR' ? '€' : this.currency
		},
		filtered() {
			const q = this.search.trim().toLowerCase()
			return this.items.filter((i) => !q || [i.name, i.reference, i.supplier, i.location].some((v) => (v || '').toLowerCase().includes(q)))
		},
		totalValue() {
			return this.items.reduce((s, i) => s + (i.value || 0), 0)
		},
		lowCount() {
			return this.items.filter((i) => i.low).length
		},
		projects() {
			return store.projects.filter((p) => !p.archived && ['manager', 'member'].includes(p.role))
		},
		exportUrl() {
			return generateUrl('/apps/gestionprojets/api/v1/stock/export')
		},
		moveTitle() {
			return this.kindLabel(this.moveForm.kind)
		},
	},
	created() {
		this.load()
	},
	methods: {
		formatDateTime,
		money(v) {
			return formatMoney(v, this.currency)
		},
		qty(v) {
			return Number(v ?? 0).toLocaleString(undefined, { maximumFractionDigits: 3 })
		},
		kindLabel(k) {
			return { in: this.t('gestionprojets', 'Entrée'), out: this.t('gestionprojets', 'Sortie'), adjust: this.t('gestionprojets', 'Inventaire') }[k] || k
		},
		async load() {
			try {
				const res = await api.stock()
				this.items = res.items
				this.canManage = res.canManage
				this.currency = res.currency || 'EUR'
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.loading = false
			}
		},
		async openOrder() {
			this.tab = 'order'
			try {
				this.order = await api.stockToOrder()
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		edit(i) {
			this.form = i ? { ...emptyItem(), ...i, minQuantity: i.minQuantity ?? '', unitCost: i.unitCost ?? '' } : emptyItem()
		},
		async saveItem() {
			const { id, ...data } = this.form
			try {
				if (id) await api.updateStockItem(id, data)
				else await api.createStockItem(data)
				this.form = null
				showSuccess(this.t('gestionprojets', 'Pièce enregistrée'))
				await this.load()
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async archive(i) {
			if (!window.confirm(this.t('gestionprojets', 'Retirer « {name} » du catalogue ? Son historique est conservé.', { name: i.name }))) return
			try {
				await api.updateStockItem(i.id, { active: false })
				await this.load()
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		startMove(item, kind) {
			this.moveForm = { item, kind, quantity: kind === 'adjust' ? String(item.quantity) : '', unitCost: item.unitCost ?? '', projectId: null, comment: '' }
			this.$nextTick(() => this.$refs.qty?.focus())
		},
		async saveMove() {
			const f = this.moveForm
			try {
				await api.stockMove(f.item.id, { kind: f.kind, quantity: f.quantity, unitCost: f.unitCost, projectId: f.projectId, comment: f.comment })
				this.moveForm = null
				showSuccess(this.t('gestionprojets', 'Stock mis à jour'))
				await this.load()
				if (this.tab === 'order') this.openOrder()
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async showHistory(item) {
			try {
				this.history = { item, moves: await api.stockMoves(item.id) }
			} catch (e) {
				showError(errorMessage(e))
			}
		},
	},
}
</script>

<style scoped lang="scss">
.gp-stock {
	padding: 16px 16px 16px 56px;
	display: flex;
	flex-direction: column;
	gap: 14px;

	&__head {
		display: flex;
		align-items: center;
		gap: 8px;
		flex-wrap: wrap;

		h2 {
			margin: 0 12px 0 0;
		}

		.spacer {
			flex: 1;
		}
	}

	&__badge {
		margin-left: 6px;
		background: #c9302c;
		color: #fff;
		border-radius: 9px;
		padding: 0 6px;
		font-size: 12px;
	}

	&__tools {
		display: flex;
		gap: 14px;
		align-items: center;
		flex-wrap: wrap;

		input {
			width: 360px;
			max-width: 100%;
		}
	}

	&__table {
		width: 100%;
		border-collapse: collapse;

		th, td {
			text-align: left;
			padding: 7px 8px;
			border-bottom: 1px solid var(--color-border);
		}

		th {
			font-size: 13px;
			color: var(--color-text-maxcontrast);
		}

		.num {
			text-align: right;
			white-space: nowrap;
		}

		tr.low td {
			background: #fff6f5;
		}
	}

	&__lowchip {
		margin-left: 6px;
		font-size: 11px;
		background: #fde8e7;
		color: #a42a24;
		padding: 1px 6px;
		border-radius: 8px;
	}

	&__in {
		color: #2d7a46;
	}

	&__actions {
		white-space: nowrap;
		text-align: right;
	}

	&__form label {
		display: flex;
		flex-direction: column;
		gap: 4px;
		margin-bottom: 10px;
		flex: 1;
	}
}
</style>
