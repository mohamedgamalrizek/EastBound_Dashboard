<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import FlowStage from '@/components/FlowStage.vue';
import FollowUpOutcome from '@/components/FollowUpOutcome.vue';
import LeadFollowUpEditor from '@/components/LeadFollowUpEditor.vue';
import { formatFollowUpDate, type LeadFollowUp } from '@/lib/leadFollowUps';
import { show } from '@/routes/trips';

type Lead = {
    id: number;
    name: string;
    phone: string | null;
    interest: string | null;
    owner: { name: string; team: string | null } | null;
    stage: string;
    latest_followup: LeadFollowUp | null;
};

const props = defineProps<{
    leads: Lead[];
    today: string;
    showOwner: boolean;
}>();
const page = usePage();
const permissions = computed(
    () => (page.props.flow as { permissions: string[] }).permissions,
);
const canFollowUp = computed(() =>
    permissions.value.includes('trips.file.create_followup'),
);
const canMarkLost = computed(() =>
    permissions.value.includes('trips.lost.mark_lost'),
);
type Tab = 'all' | 'due' | 'none';
const selectedTab = ref<Tab>('all');
const openLead = ref<number | null>(null);
const columns = computed(() => (props.showOwner ? 7 : 6));

const nextDate = (lead: Lead) => lead.latest_followup?.followup.next_date ?? '';
const due = computed(() =>
    props.leads.filter(
        (lead) => nextDate(lead) && nextDate(lead) <= props.today,
    ),
);
const withoutNextStep = computed(() =>
    props.leads.filter((lead) => !nextDate(lead)),
);
const tabs = computed(
    () =>
        [
            { id: 'all', label: 'All open clients', leads: props.leads },
            { id: 'due', label: 'Due today & overdue', leads: due.value },
            { id: 'none', label: 'No next step', leads: withoutNextStep.value },
        ] as const,
);
const rows = computed(() => {
    const current = tabs.value.find((tab) => tab.id === selectedTab.value);
    return [...(current?.leads ?? [])].sort((a, b) =>
        (nextDate(a) || '9').localeCompare(nextDate(b) || '9'),
    );
});

function selectTab(tab: Tab) {
    selectedTab.value = tab;
    openLead.value = null;
}

function daysSince(value: string): number {
    return Math.max(
        0,
        Math.round(
            (Date.parse(props.today) - Date.parse(value.slice(0, 10))) /
                86_400_000,
        ),
    );
}

function contactAge(value: string): string {
    const days = daysSince(value);
    return days === 0 ? 'today' : `${days} day${days === 1 ? '' : 's'} ago`;
}
</script>

<template>
    <div class="followups-page">
        <Head title="Follow-ups" />
        <p class="breadcrumbs">Dashboard / CRM &amp; Leads / Follow-ups</p>
        <header>
            <h1>Follow-ups</h1>
            <p class="flow-muted">
                Every open client and where we reached with them — from the
                first contact until the down payment.
            </p>
        </header>

        <div class="filters" aria-label="Follow-up filters">
            <button
                v-for="tab in tabs"
                :key="tab.id"
                type="button"
                class="flow-button small-button"
                :class="{ primary: selectedTab === tab.id }"
                :aria-pressed="selectedTab === tab.id"
                @click="selectTab(tab.id)"
            >
                {{ tab.label }} ({{ tab.leads.length }})
            </button>
        </div>

        <section class="flow-card">
            <div class="flow-scroll">
                <table class="flow-table" aria-label="Client follow-ups">
                    <thead>
                        <tr>
                            <th scope="col">Client</th>
                            <th v-if="showOwner" scope="col">Sales owner</th>
                            <th scope="col">Stage</th>
                            <th scope="col">Last contact</th>
                            <th scope="col">Where we are</th>
                            <th scope="col">Next step</th>
                            <th scope="col">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <template v-for="lead in rows" :key="lead.id">
                            <tr>
                                <td>
                                    <Link
                                        class="client-link"
                                        :href="show(lead.id)"
                                        >{{ lead.name }}</Link
                                    >
                                    <div v-if="lead.phone" class="flow-muted">
                                        {{ lead.phone }}
                                    </div>
                                    <div
                                        v-if="lead.interest"
                                        class="flow-muted"
                                    >
                                        {{ lead.interest }}
                                    </div>
                                </td>
                                <td v-if="showOwner" class="small">
                                    {{ lead.owner?.name || '—' }}
                                    <div
                                        v-if="lead.owner?.team"
                                        class="flow-muted"
                                    >
                                        {{ lead.owner.team }}
                                    </div>
                                </td>
                                <td>
                                    <FlowStage
                                        class="stage-badge"
                                        :stage="lead.stage"
                                    />
                                </td>
                                <td class="small">
                                    <template v-if="lead.latest_followup">
                                        {{
                                            formatFollowUpDate(
                                                lead.latest_followup.at,
                                            )
                                        }}
                                        <template
                                            v-if="
                                                lead.latest_followup.followup
                                                    .channel
                                            "
                                        >
                                            ·
                                            {{
                                                lead.latest_followup.followup
                                                    .channel
                                            }}
                                        </template>
                                        <div
                                            :class="
                                                daysSince(
                                                    lead.latest_followup.at,
                                                ) > 5
                                                    ? 'warning'
                                                    : 'flow-muted'
                                            "
                                        >
                                            {{
                                                contactAge(
                                                    lead.latest_followup.at,
                                                )
                                            }}
                                        </div>
                                    </template>
                                    <span v-else class="warning"
                                        >Never contacted</span
                                    >
                                </td>
                                <td class="outcome-cell">
                                    <template v-if="lead.latest_followup">
                                        <FollowUpOutcome
                                            :outcome="
                                                lead.latest_followup.followup
                                                    .outcome
                                            "
                                        />
                                        <div class="small outcome-note">
                                            {{ lead.latest_followup.message }}
                                        </div>
                                    </template>
                                    <span v-else class="flow-muted">—</span>
                                </td>
                                <td class="small">
                                    <template v-if="nextDate(lead)">
                                        <b
                                            :class="{
                                                overdue: nextDate(lead) < today,
                                                due: nextDate(lead) === today,
                                            }"
                                        >
                                            {{
                                                formatFollowUpDate(
                                                    nextDate(lead),
                                                )
                                            }}{{
                                                nextDate(lead) < today
                                                    ? ' · overdue'
                                                    : nextDate(lead) === today
                                                      ? ' · today'
                                                      : ''
                                            }}
                                        </b>
                                        <div>
                                            {{
                                                lead.latest_followup?.followup
                                                    .next_step
                                            }}
                                        </div>
                                    </template>
                                    <span v-else class="warning"
                                        >No next step</span
                                    >
                                </td>
                                <td>
                                    <button
                                        v-if="canFollowUp || canMarkLost"
                                        type="button"
                                        class="flow-button small-button"
                                        :aria-expanded="openLead === lead.id"
                                        @click="
                                            openLead =
                                                openLead === lead.id
                                                    ? null
                                                    : lead.id
                                        "
                                    >
                                        {{
                                            openLead === lead.id
                                                ? 'Close'
                                                : '+ Follow-up'
                                        }}
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="openLead === lead.id">
                                <td :colspan="columns" class="expanded-cell">
                                    <LeadFollowUpEditor
                                        :trip-id="lead.id"
                                        :client-name="lead.name"
                                        :today="today"
                                        :can-follow-up="canFollowUp"
                                        :can-mark-lost="canMarkLost"
                                        @saved="openLead = null"
                                    />
                                </td>
                            </tr>
                        </template>
                        <tr v-if="!rows.length">
                            <td class="flow-empty" :colspan="columns">
                                Nothing here. ✓
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>

<style scoped>
.breadcrumbs {
    margin-bottom: 6px;
    color: #6b7280;
    font-size: 12.5px;
}
header {
    margin-bottom: 16px;
}
.followups-page header h1 {
    margin: 0;
    line-height: 1.2;
}
.filters {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 12px;
}
.followups-page .small-button {
    min-height: 30px;
    padding: 5px 11px;
    font-size: 12px;
    white-space: nowrap;
}
.followups-page th {
    white-space: nowrap;
}
.followups-page td {
    vertical-align: middle;
}
.followups-page .flow-empty {
    padding: 34px 20px;
}
.small {
    font-size: 12px;
}
.client-link {
    color: #9f1820;
    font-weight: 600;
}
.stage-badge {
    border-radius: 999px;
    text-transform: uppercase;
    white-space: nowrap;
}
.outcome-cell {
    max-width: 280px;
}
.outcome-note {
    margin-top: 3px;
    overflow-wrap: anywhere;
}
.overdue,
.warning {
    color: #b91c1c;
}
.warning {
    font-size: 11px;
    font-weight: 600;
}
.due {
    color: #92400e;
}
.expanded-cell {
    background: #fafafa;
}
</style>
