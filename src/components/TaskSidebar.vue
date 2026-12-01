<template>
	<NcAppSidebar v-if="task"
		v-task-drop.label="canEdit ? task : null"
		:name="task.title"
		:name-editable="canEdit"
		:name-placeholder="t('gestionprojets', 'Titre de la tâche')"
		:subname="subtitle"
		:active.sync="activeTab"
		@update:name="draftTitle = $event"
		@submit-name="saveTitle"
		@dismiss-editing="draftTitle = null"
		@close="close">
		<template #secondary-actions>
			<NcActionButton :close-after-click="true" @click="copyLink">
				<template #icon>
					<LinkIcon :size="20" />
				</template>
				{{ t('gestionprojets', 'Copier le lien') }}
			</NcActionButton>
			<NcActionButton v-if="canEdit" :close-after-click="true" @click="remove">
				<template #icon>
					<DeleteIcon :size="20" />
				</template>
				{{ t('gestionprojets', 'Supprimer la tâche') }}
			</NcActionButton>
		</template>

		<!-- Détails -->
		<NcAppSidebarTab id="details" :name="t('gestionprojets', 'Détails')" :order="2">
			<template #icon>
				<InformationOutlineIcon :size="20" />
			</template>
			<div class="gp-side">
				<p v-if="task.equipmentId && equipment" class="gp-equipchip">
					🔧 <a href="#" @click.prevent="$router.push({ name: 'project', params: { id: equipment.projectId, view: 'equipment' } })">{{ [equipment.code, equipment.name].filter(Boolean).join(' · ') }}</a>
					<span v-if="equipment.location" class="gp-muted"> — {{ equipment.location }}</span>
					<span v-if="task.maintPlanId" class="gp-muted"> · {{ t('gestionprojets', 'maintenance préventive') }}</span>
				</p>
				<div v-if="task.approver && task.approvalStatus" class="gp-approval" :class="'gp-approval--' + task.approvalStatus">
					<template v-if="task.approvalStatus === 'pending'">
						<strong>⏳ {{ t('gestionprojets', 'En attente de la validation de {name}', { name: approverName }) }}</strong>
						<div v-if="isApprover" class="gp-approval__actions">
							<NcButton type="primary" :disabled="deciding" @click="decide('approve')">
								{{ t('gestionprojets', 'Approuver') }}
							</NcButton>
							<NcButton :disabled="deciding" @click="decide('reject')">
								{{ t('gestionprojets', 'Refuser…') }}
							</NcButton>
						</div>
					</template>
					<template v-else-if="task.approvalStatus === 'approved'">
						<strong>👍 {{ t('gestionprojets', 'Approuvée par {name}', { name: approverName }) }}</strong>
						<span v-if="task.approvalComment" class="gp-small">« {{ task.approvalComment }} »</span>
					</template>
					<template v-else-if="task.approvalStatus === 'rejected'">
						<strong>👎 {{ t('gestionprojets', 'Refusée par {name}', { name: approverName }) }}</strong>
						<span class="gp-small">« {{ task.approvalComment }} »</span>
						<span class="gp-small gp-muted">{{ t('gestionprojets', 'Une fois corrigée, repassez-la « En revue » pour une nouvelle validation.') }}</span>
					</template>
				</div>
				<div class="gp-form-row">
					<NcSelect :value="statusOpt"
						:options="statuses"
						label="label"
						:clearable="false"
						:disabled="!canEdit || isParent"
						:input-label="t('gestionprojets', 'Statut')"
						@input="save({ status: $event.id })" />
					<NcSelect :value="priorityOpt"
						:options="priorities"
						label="label"
						:clearable="false"
						:disabled="!canEdit"
						:input-label="t('gestionprojets', 'Priorité')"
						@input="save({ priority: $event.id })" />
				</div>
				<label v-if="canEdit && task.type !== 'milestone'" class="gp-client-approval">
					<input type="checkbox" :checked="task.clientApproval" @change="save({ clientApproval: $event.target.checked })">
					{{ t('gestionprojets', 'Validation par le client (portail) : le client valide ou refuse quand la tâche est « En revue »') }}
				</label>
				<div v-if="task.slaContractId || task.requesterEmail" class="gp-sla-box">
					<div v-if="task.requesterEmail || task.requesterName" class="gp-small">
						{{ t('gestionprojets', 'Demandeur : {n}', { n: [task.requesterName, task.requesterEmail && '<' + task.requesterEmail + '>'].filter(Boolean).join(' ') }) }}
					</div>
					<template v-if="task.slaContractId">
						<SlaChip :task="task" />
						<ul class="gp-small gp-muted">
							<li v-if="task.slaResponseDue">
								{{ t('gestionprojets', 'Prise en charge avant le {d}', { d: stamp(task.slaResponseDue) }) }}
								<template v-if="task.slaRespondedAt"> — {{ t('gestionprojets', 'faite le {d}', { d: stamp(task.slaRespondedAt) }) }}</template>
							</li>
							<li v-if="task.slaResolutionDue">
								{{ t('gestionprojets', 'Résolution avant le {d}', { d: stamp(task.slaResolutionDue) }) }}
								<template v-if="task.slaResolvedAt"> — {{ t('gestionprojets', 'faite le {d}', { d: stamp(task.slaResolvedAt) }) }}</template>
							</li>
						</ul>
					</template>
				</div>
				<label class="gp-field">
					<span>{{ t('gestionprojets', 'Validateur (approuve la tâche avant sa clôture)') }}</span>
					<select :value="task.approver || ''" :disabled="!canEdit" @change="save({ approver: $event.target.value || null })">
						<option value="">{{ t('gestionprojets', 'Aucun') }}</option>
						<option v-for="m in people" :key="m.id" :value="m.id">{{ m.name }}</option>
					</select>
				</label>
				<div class="gp-form-row">
					<NcSelect :value="typeOpt"
						:options="types"
						label="label"
						:clearable="false"
						:disabled="!canEdit"
						:input-label="t('gestionprojets', 'Type')"
						@input="save({ type: $event.id })" />
					<NcSelect :value="parentOpt"
						:options="parentOptions"
						label="label"
						:disabled="!canEdit"
						:input-label="t('gestionprojets', 'Parent')"
						:placeholder="t('gestionprojets', 'Aucun')"
						@input="save({ parentId: $event ? $event.id : null })" />
				</div>
				<div class="gp-form-row">
					<label class="gp-field">
						<span>{{ task.type === 'milestone' ? t('gestionprojets', 'Date') : t('gestionprojets', 'Début') }}</span>
						<input type="date"
							:value="task.startDate"
							:disabled="!canEdit || isParent"
							@change="onStart($event.target.value)">
					</label>
					<label v-if="task.type !== 'milestone'" class="gp-field">
						<span>{{ t('gestionprojets', 'Fin') }}</span>
						<input type="date"
							:value="task.endDate"
							:min="task.startDate"
							:disabled="!canEdit || isParent"
							:class="{ 'gp-overdue': overdue }"
							@change="save({ endDate: $event.target.value || null })">
						<span v-if="!task.endDate && !isParent" class="gp-muted gp-small">{{ t('gestionprojets', 'Fin à définir : choisissez une date dès qu\'elle est connue') }}</span>
						<a v-else-if="canEdit && !isParent"
							href="#"
							class="gp-small"
							@click.prevent="save({ endDate: null })">{{ t('gestionprojets', 'Retirer la date de fin') }}</a>
					</label>
				</div>
				<div v-if="!isParent" class="gp-form-row">
					<label class="gp-field">
						<span>{{ t('gestionprojets', 'Répéter') }}</span>
						<select :value="task.recurrence || ''"
							:disabled="!canEdit"
							@change="save({ recurrence: $event.target.value || null })">
							<option value="">{{ t('gestionprojets', 'Jamais') }}</option>
							<option value="daily">{{ t('gestionprojets', 'Chaque jour') }}</option>
							<option value="weekly">{{ t('gestionprojets', 'Chaque semaine') }}</option>
							<option value="monthly">{{ t('gestionprojets', 'Chaque mois') }}</option>
							<option value="yearly">{{ t('gestionprojets', 'Chaque année') }}</option>
						</select>
					</label>
					<label v-if="task.recurrence" class="gp-field">
						<span>{{ t('gestionprojets', 'Tous les') }}</span>
						<input type="number"
							min="1"
							max="365"
							:value="task.recurrenceInterval || 1"
							:disabled="!canEdit"
							@change="save({ recurrenceInterval: Number($event.target.value) || 1 })">
					</label>
					<label v-if="task.recurrence" class="gp-field">
						<span>{{ t('gestionprojets', 'Jusqu\'au') }}</span>
						<input type="date"
							:value="task.recurrenceEnd"
							:disabled="!canEdit"
							@change="save({ recurrenceEnd: $event.target.value || null })">
					</label>
				</div>
				<p v-if="task.recurrence" class="gp-muted gp-small">
					🔁 {{ recurrenceText }}
					<router-link v-if="task.recurrenceNextId" :to="{ name: 'task', params: { id: task.projectId, taskId: task.recurrenceNextId } }">
						{{ t('gestionprojets', 'Occurrence suivante') }}
					</router-link>
				</p>
				<p v-if="isParent" class="gp-muted gp-small">
					{{ t('gestionprojets', 'Les dates, le statut et l\'avancement de cette tâche sont calculés à partir de ses sous-tâches.') }}
				</p>
				<p v-if="floatInfo" class="gp-small" :class="{ 'gp-overdue': floatInfo.critical }">
					{{ floatInfo.text }}
				</p>

				<label v-if="task.type !== 'milestone'" class="gp-field">
					<span>{{ t('gestionprojets', 'Avancement : {p} %', { p: progressDraft ?? task.progress }) }}</span>
					<input type="range"
						min="0"
						max="100"
						step="5"
						:value="progressDraft ?? task.progress"
						:disabled="!canEdit || isParent"
						@input="progressDraft = Number($event.target.value)"
						@change="saveProgress">
				</label>

				<div v-if="task.type !== 'milestone'" class="gp-form-row">
					<label class="gp-field">
						<span>{{ t('gestionprojets', 'Charge estimée (h)') }}</span>
						<input type="number"
							min="0"
							step="0.5"
							:value="task.estimatedHours"
							:disabled="!canEdit"
							@change="save({ estimatedHours: $event.target.value === '' ? null : Number($event.target.value) })">
					</label>
					<div class="gp-field">
						<span>{{ t('gestionprojets', 'Temps passé') }}</span>
						<strong :class="{ 'gp-overdue': task.estimatedHours && task.spentHours > task.estimatedHours }">{{ formatHours(task.spentHours) }}</strong>
					</div>
				</div>

				<div v-if="task.type !== 'milestone'" class="gp-form-row">
					<label class="gp-field">
						<span>{{ task.type === 'phase' ? t('gestionprojets', 'Budget de la phase') : t('gestionprojets', 'Budget') }} ({{ currency }})</span>
						<input type="number"
							min="0"
							step="10"
							:value="task.budget"
							:placeholder="t('gestionprojets', 'Calculé (charge × taux)')"
							:disabled="!canEdit"
							@change="save({ budget: $event.target.value === '' ? null : Number($event.target.value) })">
					</label>
				</div>

				<div class="gp-field">
					<span>{{ t('gestionprojets', 'Ressources affectées') }}</span>
					<ResourcePicker v-if="canEdit" :value="assigneeValue" @input="saveAssignees" />
					<AbsenceWarning :user-ids="assigneeValue.map((a) => a.userId).filter(Boolean)"
						:start="task.startDate"
						:end="task.endDate"
						:project-id="task.projectId"
						:suggest="canEdit"
						@replace="replaceAssignee" />
					<div v-for="a in task.assignees" :key="a.id" class="gp-alloc">
						<span>{{ a.resource ? a.resource.displayName : '?' }}</span>
						<input type="number"
							min="0"
							max="200"
							step="10"
							:value="a.allocation"
							:disabled="!canEdit"
							:aria-label="t('gestionprojets', 'Allocation en %')"
							@change="saveAllocation(a, Number($event.target.value))">
						<span class="gp-muted">%</span>
					</div>
				</div>

				<div v-if="labels.length || canEdit" class="gp-field">
					<span>{{ t('gestionprojets', 'Étiquettes') }}</span>
					<NcSelect :aria-label-combobox="t('gestionprojets', 'Étiquettes')" :value="labelValue"
						:options="labels"
						:multiple="true"
						label="name"
						:disabled="!canEdit"
						:placeholder="labels.length ? t('gestionprojets', 'Choisir…') : t('gestionprojets', 'Créez des étiquettes dans l\'onglet Équipe')"
						@input="save({ labels: $event.map((l) => l.id) })">
						<template #option="option">
							<span class="gp-label-chip" :style="{ background: option.color }">{{ option.name }}</span>
						</template>
					</NcSelect>
				</div>

				<div class="gp-field">
					<span>{{ t('gestionprojets', 'Couleur dans le Gantt') }}</span>
					<div class="gp-colors">
						<button class="gp-color"
							:class="{ selected: !task.color }"
							:style="{ background: 'repeating-linear-gradient(45deg, #ccc, #ccc 3px, #fff 3px, #fff 6px)' }"
							:title="t('gestionprojets', 'Couleur du projet')"
							:disabled="!canEdit"
							@click="save({ color: null })" />
						<button v-for="c in colors"
							:key="c"
							class="gp-color"
							:class="{ selected: task.color === c }"
							:style="{ background: c }"
							:disabled="!canEdit"
							@click="save({ color: c })" />
					</div>
				</div>

				<div class="gp-field">
					<span>{{ t('gestionprojets', 'Description') }}</span>
					<template v-if="editingDesc">
						<TextEditor v-if="store.config.textEnabled" v-model="descDraft" />
						<textarea v-else v-model="descDraft" rows="8" />
						<div class="gp-row-actions">
							<NcButton @click="editingDesc = false">
								{{ t('gestionprojets', 'Annuler') }}
							</NcButton>
							<NcButton type="primary" @click="saveDescription">
								{{ t('gestionprojets', 'Enregistrer') }}
							</NcButton>
						</div>
					</template>
					<div v-else class="gp-desc" :class="{ editable: canEdit }" @click="startDesc">
						<NcRichText v-if="task.description" :text="task.description" :use-markdown="true" />
						<span v-else class="gp-muted">{{ canEdit ? t('gestionprojets', 'Ajouter une description (Markdown pris en charge)…') : t('gestionprojets', 'Pas de description') }}</span>
					</div>
				</div>

				<div class="gp-field">
					<span>{{ t('gestionprojets', 'Dépendances (prédécesseurs)') }}</span>
					<ul class="gp-deps">
						<li v-for="d in predecessors" :key="d.id">
							<span class="gp-badge gp-badge--outline" style="--gp-badge-color: #777">{{ d.type }}<template v-if="d.lagDays"> {{ d.lagDays > 0 ? '+' : '' }}{{ d.lagDays }} j</template></span>
							<a href="#" @click.prevent="openTask(d.predecessorId)">{{ titleOf(d.predecessorId) }}</a>
							<NcButton v-if="canEdit"
								type="tertiary"
								:aria-label="t('gestionprojets', 'Supprimer')"
								@click="removeDep(d)">
								<template #icon>
									<CloseIcon :size="16" />
								</template>
							</NcButton>
						</li>
					</ul>
					<div v-if="canEdit" class="gp-form-row gp-deps__add">
						<NcSelect :aria-label-combobox="t('gestionprojets', 'Ajouter un prédécesseur…')" v-model="newDep.task"
							:options="depOptions"
							label="label"
							:placeholder="t('gestionprojets', 'Ajouter un prédécesseur…')" />
						<select v-model="newDep.type" :aria-label="t('gestionprojets', 'Type de lien')">
							<option v-for="d in depTypes" :key="d.id" :value="d.id">{{ d.label }}</option>
						</select>
						<NcButton :disabled="!newDep.task" @click="addDep">
							{{ t('gestionprojets', 'Lier') }}
						</NcButton>
					</div>
					<p v-if="successors.length" class="gp-muted gp-small">
						{{ t('gestionprojets', 'Successeurs :') }} {{ successors.map((d) => titleOf(d.successorId)).join(', ') }}
					</p>
				</div>

				<CrossDependencies v-if="task.type !== 'phase'" :task-id="task.id" :can-edit="canEdit" />

				<p class="gp-muted gp-small">
					{{ t('gestionprojets', 'Créée par {name} le {date}', { name: task.createdByDisplayName, date: formatDateTime(task.createdAt) }) }}
					<template v-if="task.completedAt">
						· {{ t('gestionprojets', 'terminée le {date}', { date: formatDateTime(task.completedAt) }) }}
					</template>
				</p>
			</div>
		</NcAppSidebarTab>

		<!-- Checklist -->
		<NcAppSidebarTab id="checklist" :name="t('gestionprojets', 'Checklist')" :order="3">
			<template #icon>
				<CheckboxMarkedOutlineIcon :size="20" />
			</template>
			<div class="gp-side">
				<ProgressBar v-if="checklist.length" :value="Math.round(checklist.filter((c) => c.done).length / checklist.length * 100)" />
				<ul class="gp-checklist">
					<li v-for="item in checklist" :key="item.id" :class="{ done: item.done }">
						<NcCheckboxRadioSwitch :checked="item.done" :disabled="!canEdit" @update:checked="toggleItem(item, $event)">
							{{ item.title }}
						</NcCheckboxRadioSwitch>
						<NcButton v-if="canEdit"
							type="tertiary"
							:aria-label="t('gestionprojets', 'Supprimer')"
							@click="removeItem(item)">
							<template #icon>
								<CloseIcon :size="16" />
							</template>
						</NcButton>
					</li>
				</ul>
				<form v-if="canEdit" class="gp-inline-form" @submit.prevent="addItem">
					<input v-model="newItem" type="text" :placeholder="t('gestionprojets', 'Nouvel élément…')">
					<NcButton native-type="submit" :disabled="!newItem.trim()">
						{{ t('gestionprojets', 'Ajouter') }}
					</NcButton>
				</form>
			</div>
		</NcAppSidebarTab>

		<!-- Pièces jointes -->
		<NcAppSidebarTab id="attachments" :name="t('gestionprojets', 'Fichiers')" :order="4">
			<template #icon>
				<PaperclipIcon :size="20" />
			</template>
			<div class="gp-side">
				<ReportList :task-id="task.id" :can-delete="canManageProject" />
				<AttachmentList :project-id="task.projectId" :task-id="task.id" :compact="true" />
			</div>
		</NcAppSidebarTab>

		<!-- Commentaires -->
		<NcAppSidebarTab id="comments" :name="t('gestionprojets', 'Commentaires')" :order="1">
			<template #icon>
				<CommentOutlineIcon :size="20" />
			</template>
			<div class="gp-side">
				<TaskComments :task-id="task.id" />
			</div>
		</NcAppSidebarTab>

		<!-- Temps -->
		<NcAppSidebarTab id="time" :name="t('gestionprojets', 'Temps')" :order="5">
			<template #icon>
				<TimerIcon :size="20" />
			</template>
			<div class="gp-side">
				<div v-if="canEdit && !isParent && task.type !== 'milestone'" class="gp-timer-row">
					<TimerButton :task-id="task.id" :size="20" />
					<span v-if="store.timer && store.timer.taskId === task.id">{{ t('gestionprojets', 'Chronomètre en cours : arrêtez-le pour enregistrer le temps.') }}</span>
					<span v-else class="gp-muted">{{ t('gestionprojets', 'Démarrer le chronomètre sur cette tâche') }}</span>
				</div>
				<form v-if="canEdit" class="gp-time-form" @submit.prevent="addTime">
					<input v-model="timeForm.date" type="date" required>
					<input v-model.number="timeForm.hours"
						type="number"
						min="0.25"
						max="24"
						step="0.25"
						required
						:aria-label="t('gestionprojets', 'Heures')">
					<input v-model="timeForm.comment" type="text" :placeholder="t('gestionprojets', 'Commentaire')">
					<NcButton native-type="submit" type="primary">
						{{ t('gestionprojets', 'Saisir') }}
					</NcButton>
				</form>
				<p>
					<strong>{{ t('gestionprojets', 'Total : {h}', { h: formatHours(task.spentHours) }) }}</strong>
					<template v-if="task.estimatedHours">
						/ {{ formatHours(task.estimatedHours) }} {{ t('gestionprojets', 'estimées') }}
					</template>
				</p>
				<ul class="gp-time-list">
					<li v-for="e in timeEntries" :key="e.id">
						<NcAvatar :user="e.userId" :size="24" :show-user-status="false" />
						<div>
							<strong>{{ formatHours(e.hours) }}</strong> · {{ formatDate(e.date) }} · {{ e.userDisplayName }}
							<div v-if="e.comment" class="gp-muted">
								{{ e.comment }}
							</div>
						</div>
						<NcButton v-if="canDeleteTime(e)"
							type="tertiary"
							:aria-label="t('gestionprojets', 'Supprimer')"
							@click="removeTime(e)">
							<template #icon>
								<CloseIcon :size="16" />
							</template>
						</NcButton>
					</li>
				</ul>

				<template v-if="cospendEnabled">
					<h3 class="gp-side__title">
						{{ t('gestionprojets', 'Dépenses (Cospend)') }}
						<NcButton v-if="canEdit" type="secondary" @click="showExpense = true">
							<template #icon>
								<CashPlusIcon :size="20" />
							</template>
							{{ t('gestionprojets', 'Ajouter') }}
						</NcButton>
					</h3>
					<p v-if="taskExpenses.length">
						<strong>{{ t('gestionprojets', 'Total : {a}', { a: formatMoney(taskExpensesTotal, expensesCurrency) }) }}</strong>
					</p>
					<p v-else class="gp-muted">
						{{ t('gestionprojets', 'Aucune dépense rattachée à cette tâche.') }}
					</p>
					<ul class="gp-time-list">
						<li v-for="b in taskExpenses" :key="b.id">
							<span class="gp-expense-dot" :style="{ background: b.categoryColor }" :title="b.category" />
							<div>
								<a :href="b.url" target="_blank"><strong>{{ formatMoney(b.amount, expensesCurrency) }}</strong> · {{ b.what }}</a>
								<div class="gp-muted">
									{{ formatDate(b.date) }} · {{ b.payer }} · {{ b.category }}
								</div>
							</div>
						</li>
					</ul>
					<ExpenseModal v-if="showExpense" :task="task" @saved="loadExpenses" @close="showExpense = false" />
				</template>
			</div>
		</NcAppSidebarTab>

		<!-- Historique -->
		<NcAppSidebarTab id="history" :name="t('gestionprojets', 'Historique')" :order="6">
			<template #icon>
				<HistoryIcon :size="20" />
			</template>
			<div class="gp-side">
				<ActivityList :events="history" :compact="true" />
			</div>
		</NcAppSidebarTab>
	</NcAppSidebar>
</template>

<script>
import {
	NcActionButton, NcAppSidebar, NcAppSidebarTab, NcAvatar, NcButton, NcCheckboxRadioSwitch, NcRichText, NcSelect,
} from '@nextcloud/vue'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { generateUrl } from '@nextcloud/router'
import { getCurrentUser } from '@nextcloud/auth'
import InformationOutlineIcon from 'vue-material-design-icons/InformationOutline.vue'
import CheckboxMarkedOutlineIcon from 'vue-material-design-icons/CheckboxMarkedOutline.vue'
import PaperclipIcon from 'vue-material-design-icons/Paperclip.vue'
import CommentOutlineIcon from 'vue-material-design-icons/CommentOutline.vue'
import TimerIcon from 'vue-material-design-icons/Timer.vue'
import TimerButton from './TimerButton.vue'
import AbsenceWarning from './AbsenceWarning.vue'
import HistoryIcon from 'vue-material-design-icons/History.vue'
import LinkIcon from 'vue-material-design-icons/Link.vue'
import DeleteIcon from 'vue-material-design-icons/Delete.vue'
import CloseIcon from 'vue-material-design-icons/Close.vue'

import ResourcePicker from './ResourcePicker.vue'
import AttachmentList from './AttachmentList.vue'
import ReportList from './ReportList.vue'
import SlaChip from './SlaChip.vue'
import CrossDependencies from './CrossDependencies.vue'
import ActivityList from './ActivityList.vue'
import ProgressBar from './ProgressBar.vue'
import TaskComments from './TaskComments.vue'
import TextEditor from './TextEditor.vue'
import ExpenseModal from './ExpenseModal.vue'
import CashPlusIcon from 'vue-material-design-icons/CashPlus.vue'
import { api, errorMessage } from '../services/api.js'
import { store, getters, actions } from '../store/index.js'
import { TASK_STATUSES, PRIORITIES, TASK_TYPES, DEPENDENCY_TYPES, COLORS, byId, statusOf } from '../utils/constants.js'
import { formatDate, formatDateTime, formatHours, formatMoney, isOverdue, todayISO, diffDays, addDays } from '../utils/dates.js'

export default {
	name: 'TaskSidebar',
	components: {
		SlaChip,
		NcActionButton, NcAppSidebar, NcAppSidebarTab, NcAvatar, NcButton, NcCheckboxRadioSwitch, NcRichText, NcSelect,
		InformationOutlineIcon, CheckboxMarkedOutlineIcon, PaperclipIcon, CommentOutlineIcon, TimerIcon, TimerButton, AbsenceWarning, HistoryIcon, LinkIcon, DeleteIcon, CloseIcon,
		ResourcePicker, AttachmentList, ReportList, CrossDependencies, ActivityList, ProgressBar, TaskComments, TextEditor, ExpenseModal, CashPlusIcon,
	},
	props: {
		taskId: { type: Number, required: true },
	},
	data() {
		return {
			store,
			deciding: false,
			// Les commentaires d'abord (premier onglet), puis les détails
			activeTab: 'comments',
			statuses: TASK_STATUSES,
			priorities: PRIORITIES,
			types: TASK_TYPES,
			depTypes: DEPENDENCY_TYPES,
			colors: COLORS,
			detail: null,
			draftTitle: null,
			progressDraft: null,
			editingDesc: false,
			descDraft: '',
			newItem: '',
			newDep: { task: null, type: 'FS' },
			timeEntries: [],
			taskExpenses: [],
			expensesCurrency: 'EUR',
			showExpense: false,
			timeForm: { date: todayISO(), hours: 1, comment: '' },
			history: [],
			equipment: null,
		}
	},
	computed: {
		/** Comptes de l'équipe pouvant valider (membres individuels et propriétaire) */
		people() {
			const p = store.project
			const list = (p?.members || []).filter((m) => m.type === 'user').map((m) => ({ id: m.principal, name: m.displayName }))
			if (p?.ownerId && !list.some((m) => m.id === p.ownerId)) list.unshift({ id: p.ownerId, name: p.ownerDisplayName })
			return list
		},
		approverName() {
			return this.people.find((m) => m.id === this.task.approver)?.name || this.task.approver
		},
		isApprover() {
			return this.task.approver === getCurrentUser()?.uid
		},
		recurrenceText() {
			const t = this.task
			const n = t.recurrenceInterval || 1
			const shift = n > 1
				? this.t('gestionprojets', 'de {n} {unit}', {
					n,
					unit: { daily: this.t('gestionprojets', 'jours'), weekly: this.t('gestionprojets', 'semaines'), monthly: this.t('gestionprojets', 'mois'), yearly: this.t('gestionprojets', 'ans') }[t.recurrence],
				})
				: { daily: this.t('gestionprojets', 'd\'un jour'), weekly: this.t('gestionprojets', 'd\'une semaine'), monthly: this.t('gestionprojets', 'd\'un mois'), yearly: this.t('gestionprojets', 'd\'un an') }[t.recurrence]
			const text = this.t('gestionprojets', 'Quand elle est terminée, l\'occurrence suivante est créée, décalée {shift}.', { shift })
			return t.recurrenceEnd ? text + ' ' + this.t('gestionprojets', 'Dernière occurrence au plus tard le {d}.', { d: formatDate(t.recurrenceEnd) }) : text
		},
		cospendEnabled() {
			return !!(store.config.cospendEnabled && store.project?.cospendProjectId)
		},
		taskExpensesTotal() {
			return this.taskExpenses.reduce((sum, b) => sum + b.amount, 0)
		},
		task() {
			return getters.taskById(this.taskId)
		},
		canEdit() {
			return getters.canEdit()
		},
		canManageProject() {
			return getters.canManage()
		},
		currency() {
			return store.config.currency === 'EUR' ? '€' : store.config.currency
		},
		isParent() {
			return getters.hasChildren(this.taskId)
		},
		overdue() {
			return isOverdue(this.task)
		},
		subtitle() {
			const parts = [statusOf(this.task.status).label]
			if (this.task.startDate && this.task.endDate) {
				parts.push(formatDate(this.task.startDate) + ' → ' + formatDate(this.task.endDate)
					+ ' (' + (diffDays(this.task.startDate, this.task.endDate) + 1) + ' j)')
			} else if (this.task.startDate && this.task.type !== 'milestone') {
				parts.push(this.t('gestionprojets', 'depuis le {d}, fin à définir', { d: formatDate(this.task.startDate) }))
			}
			return parts.join(' · ')
		},
		statusOpt() {
			return byId(TASK_STATUSES, this.task.status)
		},
		priorityOpt() {
			return byId(PRIORITIES, this.task.priority)
		},
		typeOpt() {
			return byId(TASK_TYPES, this.task.type)
		},
		descendants() {
			const ids = new Set([this.taskId])
			let changed = true
			while (changed) {
				changed = false
				for (const t of store.tasks) {
					if (t.parentId && ids.has(t.parentId) && !ids.has(t.id)) {
						ids.add(t.id)
						changed = true
					}
				}
			}
			return ids
		},
		parentOptions() {
			return getters.tree()
				.filter(({ task }) => !this.descendants.has(task.id) && task.type !== 'milestone')
				.map(({ task, level }) => ({ id: task.id, label: ' '.repeat(level) + task.title }))
		},
		parentOpt() {
			return this.task.parentId ? this.parentOptions.find((p) => p.id === this.task.parentId) || null : null
		},
		labels() {
			return store.project?.labels || []
		},
		labelValue() {
			return this.labels.filter((l) => this.task.labels.includes(l.id))
		},
		assigneeValue() {
			return this.task.assignees.filter((a) => a.resource).map((a) => ({
				key: a.resource.userId ? 'u:' + a.resource.userId : 'r:' + a.resourceId,
				label: a.resource.displayName,
				resourceId: a.resourceId,
				userId: a.resource.userId || null,
			}))
		},
		predecessors() {
			return store.dependencies.filter((d) => d.successorId === this.taskId)
		},
		successors() {
			return store.dependencies.filter((d) => d.predecessorId === this.taskId)
		},
		depOptions() {
			const linked = new Set(this.predecessors.map((d) => d.predecessorId))
			return getters.tree()
				.filter(({ task }) => task.id !== this.taskId && !linked.has(task.id))
				.map(({ task, level }) => ({ id: task.id, label: ' '.repeat(level) + task.title }))
		},
		checklist() {
			return this.detail?.checklistItems || []
		},
		floatInfo() {
			const f = store.float[this.taskId]
			if (f === undefined || this.task.status === 'done') return null
			if (f <= 0) return { critical: true, text: '● ' + this.t('gestionprojets', 'Tâche sur le chemin critique : tout retard décale la fin du projet.') }
			return { critical: false, text: this.t('gestionprojets', 'Marge disponible : {n} jour(s)', { n: f }) }
		},
	},
	watch: {
		'task.equipmentId': {
			immediate: true,
			async handler(id) {
				this.equipment = null
				if (id) {
					try {
						this.equipment = await api.getEquipment(id)
					} catch (e) {
						// équipement inaccessible
					}
				}
			},
		},
		taskId: {
			immediate: true,
			handler() {
				this.activeTab = 'comments'
				this.editingDesc = false
				this.progressDraft = null
				this.loadDetail()
			},
		},
		activeTab(tab) {
			if (tab === 'time') {
				this.loadTime()
				this.loadExpenses()
			}
			if (tab === 'history') this.loadHistory()
		},
		'store.revision'() {
			if (this.activeTab === 'history') this.loadHistory()
			if (this.activeTab === 'time') this.loadTime()
		},
	},
	methods: {
		stamp(ts) {
			return new Date(ts * 1000).toLocaleString(undefined, { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' })
		},
		formatDate,
		formatMoney,
		formatDateTime,
		formatHours,
		titleOf(id) {
			return getters.taskById(id)?.title || '#' + id
		},
		openTask(id) {
			actions.openTask(id)
		},
		close() {
			actions.closeTask()
			if (this.$route.name === 'task') {
				this.$router.replace({ name: 'project', params: { id: store.project.id, view: 'list' } })
			}
		},
		async loadDetail() {
			try {
				this.detail = await api.getTask(this.taskId)
			} catch (e) {
				if (e?.response?.status === 404) {
					showError(this.t('gestionprojets', 'Tâche introuvable'))
					actions.closeTask()
				}
			}
		},
		async decide(decision) {
			let comment = ''
			if (decision === 'reject') {
				comment = window.prompt(this.t('gestionprojets', 'Motif du refus (ce qui doit être corrigé) :'))
				if (!comment || !comment.trim()) return
			}
			this.deciding = true
			try {
				await api.decideApproval(this.taskId, decision, comment)
				await actions.loadProject(store.project.id)
				this.loadDetail()
				showSuccess(decision === 'approve'
					? this.t('gestionprojets', 'Tâche approuvée et terminée')
					: this.t('gestionprojets', 'Tâche refusée : elle repasse « En cours »'))
			} catch (e) {
				showError(errorMessage(e))
			} finally {
				this.deciding = false
			}
		},
		async save(data) {
			try {
				await actions.updateTask(this.taskId, data)
			} catch (e) {
				// erreur affichée
			}
		},
		saveTitle() {
			const title = (this.draftTitle ?? '').trim()
			if (title && title !== this.task.title) this.save({ title })
			this.draftTitle = null
		},
		onStart(value) {
			if (!value) return this.save({ startDate: null })
			if (this.task.type === 'milestone') return this.save({ startDate: value, endDate: value })
			// Conserve la durée lorsqu'on déplace le début
			if (this.task.startDate && this.task.endDate) {
				const dur = diffDays(this.task.startDate, this.task.endDate)
				return this.save({ startDate: value, endDate: addDays(value, dur) })
			}
			return this.save({ startDate: value, endDate: this.task.endDate && this.task.endDate >= value ? this.task.endDate : value })
		},
		async saveProgress() {
			const p = this.progressDraft
			this.progressDraft = null
			if (p !== null && p !== this.task.progress) await this.save({ progress: p })
		},
		replaceAssignee({ from, to }) {
			const list = this.assigneeValue.filter((a) => a.userId !== from)
			list.push({ key: 'u:' + to, userId: to, resourceId: null })
			this.saveAssignees(list)
		},
		saveAssignees(list) {
			const existing = Object.fromEntries(this.task.assignees.map((a) => [a.resourceId, a.allocation]))
			this.save({
				assignees: list.map((o) => ({
					resourceId: o.resourceId,
					userId: o.resourceId ? undefined : o.userId,
					allocation: existing[o.resourceId] ?? 100,
				})),
			})
		},
		saveAllocation(a, value) {
			this.save({
				assignees: this.task.assignees.map((x) => ({ resourceId: x.resourceId, allocation: x.id === a.id ? value : x.allocation })),
			})
		},
		startDesc() {
			if (!this.canEdit) return
			this.descDraft = this.task.description || ''
			this.editingDesc = true
		},
		async saveDescription() {
			await this.save({ description: this.descDraft.trim() })
			this.editingDesc = false
		},
		async addDep() {
			await actions.addDependency(this.newDep.task.id, this.taskId, this.newDep.type, 0).catch(() => {})
			this.newDep = { task: null, type: 'FS' }
		},
		async removeDep(d) {
			await actions.deleteDependency(d.id)
		},
		async addItem() {
			try {
				const item = await api.addChecklistItem(this.taskId, this.newItem.trim())
				this.detail.checklistItems.push(item)
				this.newItem = ''
				this.syncChecklist()
			} catch (e) {
				showError(errorMessage(e))
			}
		},
		async toggleItem(item, done) {
			item.done = done
			await api.updateChecklistItem(item.id, { done })
			this.syncChecklist()
		},
		async removeItem(item) {
			await api.deleteChecklistItem(item.id)
			this.detail.checklistItems = this.detail.checklistItems.filter((i) => i.id !== item.id)
			this.syncChecklist()
		},
		syncChecklist() {
			this.task.checklist = { total: this.checklist.length, done: this.checklist.filter((c) => c.done).length }
		},
		async loadExpenses() {
			if (!this.cospendEnabled) return
			try {
				const ex = await api.getExpenses(store.project.id)
				this.expensesCurrency = ex?.currency || store.config.currency
				this.taskExpenses = (ex?.bills || []).filter((b) => b.taskId === this.taskId)
			} catch (e) {
				this.taskExpenses = []
			}
		},
		async loadTime() {
			this.timeEntries = await api.taskTimeEntries(this.taskId)
		},
		canDeleteTime(e) {
			return this.canEdit && (e.userId === getCurrentUser()?.uid || getters.canManage())
		},
		async addTime() {
			try {
				const e = await api.addTimeEntry(this.taskId, this.timeForm)
				this.timeEntries.unshift(e)
				this.task.spentHours = Math.round((this.task.spentHours + e.hours) * 100) / 100
				this.timeForm.comment = ''
				actions.touch()
			} catch (err) {
				showError(errorMessage(err))
			}
		},
		async removeTime(e) {
			await api.deleteTimeEntry(e.id)
			this.timeEntries = this.timeEntries.filter((x) => x.id !== e.id)
			this.task.spentHours = Math.max(0, Math.round((this.task.spentHours - e.hours) * 100) / 100)
			actions.touch()
		},
		async loadHistory() {
			this.history = await api.projectEvents(store.project.id, { taskId: this.taskId, limit: 100 })
		},
		async copyLink() {
			const url = window.location.origin + generateUrl('/apps/gestionprojets/projects/{p}/tasks/{t}', { p: store.project.id, t: this.taskId })
			try {
				await navigator.clipboard.writeText(url)
				showSuccess(this.t('gestionprojets', 'Lien copié'))
			} catch (e) {
				window.prompt(this.t('gestionprojets', 'Lien de la tâche'), url)
			}
		},
		async remove() {
			const msg = this.isParent
				? this.t('gestionprojets', 'Supprimer « {title} » et toutes ses sous-tâches ?', { title: this.task.title })
				: this.t('gestionprojets', 'Supprimer « {title} » ?', { title: this.task.title })
			if (window.confirm(msg)) {
				await actions.deleteTask(this.taskId)
			}
		},
	},
}
</script>

<style scoped lang="scss">
.gp-client-approval {
	display: flex;
	gap: 6px;
	align-items: flex-start;
	margin: 4px 0;
	font-size: .92em;
}
.gp-sla-box {
	margin: 4px 0 8px;
	padding: 6px 8px;
	border-radius: var(--border-radius-large);
	background: var(--color-background-hover);
	ul { margin: 4px 0 0 16px; list-style: disc; }
}
.gp-side {
	display: flex;
	flex-direction: column;
	gap: 14px;
	padding: 4px 2px 24px;
}

.gp-equipchip {
	margin: 0 0 10px;
	padding: 6px 10px;
	border-radius: var(--border-radius-large);
	background: var(--color-background-hover);
}

.gp-timer-row {
	display: flex;
	align-items: center;
	gap: 8px;
	margin-bottom: 12px;
}

.gp-small {
	font-size: 12px;
	margin: -6px 0 0;
}

.gp-alloc {
	display: flex;
	align-items: center;
	gap: 6px;
	font-size: 13px;

	span:first-child {
		flex: 1;
	}

	input {
		width: 70px;
		margin: 0;
	}
}

.gp-desc {
	padding: 6px 8px;
	border-radius: var(--border-radius);
	min-height: 36px;

	&.editable {
		cursor: text;

		&:hover {
			background: var(--color-background-hover);
		}
	}
}

.gp-row-actions {
	display: flex;
	justify-content: flex-end;
	gap: 8px;
}

.gp-deps li {
	display: flex;
	align-items: center;
	gap: 6px;

	a {
		flex: 1;
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
	}
}

.gp-deps__add {
	align-items: center;
}

.gp-checklist li {
	display: flex;
	align-items: center;
	justify-content: space-between;

	&.done :deep(.checkbox-content__text) {
		text-decoration: line-through;
		color: var(--color-text-maxcontrast);
	}
}

.gp-inline-form, .gp-time-form {
	display: flex;
	gap: 6px;
	flex-wrap: wrap;

	input[type="text"] {
		flex: 1 1 140px;
		margin: 0;
	}

	input[type="number"] {
		width: 80px;
		margin: 0;
	}

	input[type="date"] {
		margin: 0;
	}
}

.gp-side__title {
	display: flex;
	align-items: center;
	justify-content: space-between;
	margin: 20px 0 8px;
	font-size: 15px;
}

.gp-expense-dot {
	width: 10px;
	height: 10px;
	margin-top: 5px;
	border-radius: 50%;
	flex-shrink: 0;
}

.gp-time-list a {
	color: inherit;
}

.gp-time-list li {
	display: flex;
	align-items: flex-start;
	gap: 8px;
	padding: 6px 0;
	border-bottom: 1px solid var(--color-border);
	font-size: 13px;

	> div {
		flex: 1;
	}
}
.gp-approval {
	display: flex;
	flex-direction: column;
	gap: 4px;
	margin-bottom: 12px;
	padding: 10px 12px;
	border-radius: var(--border-radius-large, 10px);
	border-left: 5px solid #8a8a8a;
	background: var(--color-background-hover);

	&--pending { border-left-color: #c08a00; }
	&--approved { border-left-color: #2d7b41; }
	&--rejected { border-left-color: #c9302c; }

	&__actions {
		display: flex;
		gap: 8px;
		margin-top: 4px;
	}
}
</style>
