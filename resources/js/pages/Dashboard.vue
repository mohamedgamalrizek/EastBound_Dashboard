<script setup lang="ts">
import { Head, Link, usePage, useForm, router } from "@inertiajs/vue3";
import { computed, ref } from "vue";
import FlowIcon from "@/components/FlowIcon.vue";
import { update } from "@/routes/trips";
type Task = {
    key: string;
    id: number | null;
    name: string;
    reference: string;
    stage: string | null;
    tag: string;
    color: string;
    description: string;
    assign: boolean;
    url: string;
};
type Stage = { key: string; label: string; count: number };
const props = defineProps<{
    tasks: Task[];
    pipeline: Stage[];
    metrics: {
        revenue: number;
        orders: number;
        profit: number;
        margin: number;
        receivables: number;
        payables: number;
        overdue: number;
    } | null;
    reps: { id: number; name: string; team: string | null }[];
}>();
const page = usePage();
const role = computed(() => String(page.props.auth.user.role));
const gm = computed(() => ["gm", "ceo"].includes(role.value));
const help = ref(false);
const selected = ref<string | null>(null);
const assigning = ref<number | null>(null);
const owners = ref<Record<number, string>>({});
const form = useForm({ action: "assign", owner_id: "" });
function assign(task: Task) {
    if (!task.id) return;
    assigning.value = task.id;
    form.owner_id = owners.value[task.id] || "";
    form.post(update.url(task.id), {
        preserveScroll: true,
        onFinish: () => {
            assigning.value = null;
        },
    });
}
const descriptions: Record<string, string> = {
    rep: "New leads, drafts, approved quotations and customer payments you need to collect.",
    manager: "Quotations submitted by sales reps that need your approval.",
    accounting:
        "Payment proofs to verify, vendor payments due in the next 14 days, trips ready to close.",
    reservation: "Sales Orders whose services still need booking.",
    b2bsales: "Booking requests from partner agencies waiting for your approval.",
};
const money = (value: number) =>
    new Intl.NumberFormat("en-US", {
        style: "currency",
        currency: "USD",
        maximumFractionDigits: 2,
    }).format(value / 100);
const maxCount = computed(() => Math.max(1, ...props.pipeline.map((p) => p.count)));
const filtered = computed(() =>
    selected.value
        ? props.tasks.filter((t) =>
              selected.value === "program"
                  ? ["quotation", "changes"].includes(t.stage || "")
                  : t.stage === selected.value,
          )
        : props.tasks,
);
const flowNodes = [
    { label: "Lead & Assignment", owner: "Sales Manager", icon: "target", stages: ["new"] },
    { label: "Trip Program", owner: "Sales Rep", icon: "map", stages: ["quotation", "changes"] },
    {
        label: "Manager Approval",
        owner: "Sales Manager",
        icon: "check",
        stages: ["pending_approval"],
    },
    { label: "Awaiting Client Acceptance", owner: "Sales Rep", icon: "file", stages: ["approved"] },
    { label: "Awaiting Down Payment", owner: "Accounting", icon: "card", stages: ["accepted"] },
    { label: "Booking & Costs", owner: "Reservation", icon: "brief", stages: ["sales_order"] },
    { label: "Vendor Payments", owner: "Accounting", icon: "dollar", stages: ["booked"] },
    { label: "Confirmed Trip", owner: "Accounting", icon: "check", stages: ["completed"] },
];
const count = (stages: string[]) =>
    props.pipeline.filter((p) => stages.includes(p.key)).reduce((n, p) => n + p.count, 0);
const filter = (key: string) => {
    selected.value = selected.value === key ? null : key;
};
</script>
<template>
    <div>
        <Head :title="gm ? 'General Manager Dashboard' : 'My Tasks'" />
        <p class="dash-crumbs">Dashboard &nbsp;/&nbsp; {{ gm ? "General Manager" : "My Tasks" }}</p>
        <div class="sales-heading">
            <h1>
                {{
                    gm
                        ? "General Manager Dashboard"
                        : `Waiting for you, ${page.props.auth.user.name.split(" ")[0]}`
                }}
            </h1>
            <div class="sales-actions" style="margin: 0">
                <button
                    class="flow-icon-button"
                    title="Refresh dashboard"
                    aria-label="Refresh dashboard"
                    @click="router.reload({ only: ['tasks', 'pipeline', 'metrics', 'reps'] })"
                >
                    <FlowIcon name="refresh" /></button
                ><button class="flow-button" @click="help = !help" :aria-expanded="help">
                    How it works
                </button>
            </div>
        </div>
        <div v-if="!gm" class="flow-info">
            {{ descriptions[role] }} Items land here (and in the bell) automatically when the
            previous step hands the file to you.
        </div>
        <section v-if="help" class="flow-card">
            <h2><FlowIcon name="share" /> How trips move through the system</h2>
            <div class="flow-body">
                <p>Sales → Manager → Accounting → Reservation → Accounting</p>
                <p class="flow-muted">
                    Each account can perform only its assigned actions. Approval returns the file to
                    Sales; confirming the first payment creates the Sales Order. Accounting closes
                    the trip after travel and full settlement.
                </p>
                <p class="flow-muted" v-if="gm">
                    Financial totals cover trip Sales Orders. B2B requests and collections appear in
                    Alerts &amp; approvals. Profit uses recorded booking costs; unrecorded costs and
                    company expenses are not included.
                </p>
            </div>
        </section>
        <div v-if="gm && metrics" class="dash-kpis">
            <article class="dash-kpi">
                <div>Confirmed sales (Sales Orders)</div>
                <strong>{{ money(metrics.revenue) }}</strong
                ><small>{{ metrics.orders }} orders</small>
            </article>
            <article class="dash-kpi">
                <div>Gross profit on booked services</div>
                <strong>{{ money(metrics.profit) }}</strong
                ><small>{{ metrics.margin }}% margin</small>
            </article>
            <article class="dash-kpi">
                <div>Customer receivables</div>
                <strong>{{ money(metrics.receivables) }}</strong
                ><small>outstanding on orders</small>
            </article>
            <article class="dash-kpi">
                <div>Vendor payables</div>
                <strong>{{ money(metrics.payables) }}</strong
                ><small class="dash-danger">{{ metrics.overdue }} overdue</small>
            </article>
        </div>
        <div :class="{ 'dash-columns': gm }">
            <section v-if="gm" class="flow-card">
                <h2>Pipeline by stage</h2>
                <div class="flow-body">
                    <button
                        v-for="stage in pipeline"
                        :key="stage.key"
                        class="dash-bar-row"
                        :class="{ selected: selected === stage.key }"
                        @click="filter(stage.key)"
                        :aria-pressed="selected === stage.key"
                    >
                        <span>{{ stage.label }}</span
                        ><span class="dash-bar"
                            ><span
                                :style="{ width: `${(stage.count / maxCount) * 100}%` }"
                            ></span></span
                        ><b>{{ stage.count }}</b>
                    </button>
                    <p class="flow-muted" style="margin-top: 16px">
                        Select a stage to filter its alerts below.
                    </p>
                </div>
            </section>
            <section class="flow-card">
                <h2>
                    <FlowIcon :name="gm ? 'bell' : 'inbox'" />{{
                        gm ? "Alerts & approvals" : "My Tasks"
                    }}<span class="hint">{{ filtered.length }}{{ gm ? "" : " open" }}</span>
                </h2>
                <div v-if="selected" class="flow-body">
                    <span class="flow-muted">{{
                        selected === "program"
                            ? "Trip Program"
                            : pipeline.find((p) => p.key === selected)?.label
                    }}</span
                    ><button class="flow-button" style="margin-left: 12px" @click="selected = null">
                        Show all
                    </button>
                </div>
                <p v-if="!filtered.length" class="flow-empty">
                    {{
                        selected
                            ? "No alerts for this stage."
                            : gm
                              ? "No alerts."
                              : "Nothing waiting for you right now."
                    }}
                </p>
                <div v-for="task in filtered" :key="task.key" class="flow-task">
                    <span class="sales-badge" :class="'stage-' + task.color">{{ task.tag }}</span>
                    <div class="flow-task-text">
                        <b>{{ task.name }}</b
                        ><span v-if="!gm" class="flow-muted"> · {{ task.reference }}</span
                        ><small>{{ task.description }}</small>
                    </div>
                    <form
                        v-if="task.assign && task.id"
                        class="dash-assign"
                        @submit.prevent="assign(task)"
                    >
                        <select
                            v-model="owners[task.id]"
                            required
                            aria-label="Assign to sales owner"
                        >
                            <option value="" disabled>Assign to sales owner</option>
                            <option v-for="rep in reps" :key="rep.id" :value="String(rep.id)">
                                {{ rep.name }} · {{ rep.team }}
                            </option></select
                        ><button class="flow-button" :disabled="form.processing">
                            {{ assigning === task.id ? "Assigning…" : "Assign" }}
                        </button>
                    </form>
                    <Link :href="task.url" class="flow-button">{{
                        gm || !task.id ? "Open" : "Open file"
                    }}</Link>
                </div>
                <p v-for="(error, key) in form.errors" :key="key" class="flow-error flow-body">
                    {{ error }}
                </p>
            </section>
        </div>
        <section v-if="gm && pipeline.length > 0" class="flow-card">
            <h2>
                <FlowIcon name="share" /> Trip workflow
                <span class="hint">Live files by workflow step</span>
            </h2>
            <div class="dash-flow">
                <template v-for="(node, i) in flowNodes" :key="node.label"
                    ><button
                        class="dash-node"
                        :class="{
                            selected:
                                node.stages.includes(selected || '') ||
                                (selected === 'program' && node.stages.length > 1),
                        }"
                        @click="filter(node.stages.length > 1 ? 'program' : node.stages[0])"
                        :aria-label="`${node.label}: ${count(node.stages)} files`"
                    >
                        <span class="dash-node-top"
                            ><FlowIcon :name="node.icon" /><span>{{
                                String(i + 1).padStart(2, "0")
                            }}</span></span
                        ><b>{{ node.label }}</b><small>{{ node.owner }}</small
                        ><strong>{{ count(node.stages) }} <span>files</span></strong></button
                    ><span v-if="i < flowNodes.length - 1" class="dash-arrow" aria-hidden="true"
                        >→</span
                    ></template
                >
            </div>
            <div class="dash-flow-note">
                <FlowIcon name="refresh" :size="15" /> Returned to Sales → Trip Program → Manager
                Approval
                <span class="sales-badge stage-red"
                    >{{ pipeline.find((p) => p.key === "changes")?.count || 0 }} returned</span
                >
            </div>
        </section>
    </div>
</template>
<style scoped>
.dash-crumbs {
    font-size: 12.5px;
    color: #6b7280;
    margin-bottom: 6px;
}
.sales-heading h1 {
    margin: 0;
}
.dash-kpis {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 14px;
    margin-bottom: 18px;
}
.dash-kpi {
    background: white;
    border: 1px solid #e8eaef;
    border-radius: 12px;
    padding: 16px 18px;
}
.dash-kpi div {
    font-size: 12px;
    color: #6b7280;
    font-weight: 600;
}
.dash-kpi strong {
    display: block;
    font-size: clamp(20px, 2.2vw, 26px);
    font-weight: 700;
    margin-top: 2px;
}
.dash-kpi small {
    font-size: 12px;
    color: #6b7280;
}
.dash-kpi .dash-danger {
    color: #b91c1c;
    font-weight: 600;
}
.dash-columns {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 14px;
    align-items: start;
}
.dash-bar-row {
    display: flex;
    width: 100%;
    align-items: center;
    gap: 10px;
    margin: 7px 0;
    text-align: left;
    font-size: 12px;
    padding: 3px 0;
    cursor: pointer;
    border-radius: 6px;
}
.dash-bar-row > span:first-child {
    width: 170px;
}
.dash-bar-row b {
    width: 24px;
    text-align: right;
}
.dash-bar {
    flex: 1;
    background: #f1f5f9;
    border-radius: 6px;
    height: 12px;
    overflow: hidden;
}
.dash-bar > span {
    display: block;
    background: #9f1820;
    height: 12px;
    border-radius: 6px;
    transition: width 0.3s;
}
.dash-bar-row.selected {
    background: #fdf2f3;
}
.dash-assign {
    display: flex;
    gap: 6px;
    max-width: 320px;
}
.dash-flow {
    display: flex;
    overflow-x: auto;
    padding: 24px 20px;
    align-items: center;
}
.dash-node {
    flex: 1 0 135px;
    min-height: 168px;
    text-align: left;
    border: 1px solid #e8eaef;
    border-radius: 10px;
    padding: 12px;
    background: #fafbfc;
    cursor: pointer;
}
.dash-node:hover,
.dash-node.selected {
    border-color: #9f1820;
    background: #fff5f5;
}
.dash-node-top {
    display: flex;
    justify-content: space-between;
    color: #9f1820;
    margin-bottom: 14px;
}
.dash-node-top span {
    font-size: 11px;
}
.dash-node > b {
    display: block;
    font-size: 12px;
    min-height: 36px;
}
.dash-node small {
    font-size: 11px;
    color: #6b7280;
}
.dash-node strong {
    display: block;
    color: #9f1820;
    font-size: 24px;
    margin-top: 12px;
}
.dash-node strong span {
    font-size: 11px;
    font-weight: 400;
    color: #6b7280;
}
.dash-arrow {
    padding: 0 6px;
    color: #9f1820;
}
.dash-flow-note {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
    padding: 12px 20px;
    background: #fafbfc;
    border-top: 1px solid #eef0f3;
    font-size: 12px;
    color: #6b7280;
}
@media (max-width: 1100px) {
    .dash-kpis {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .dash-columns {
        grid-template-columns: 1fr;
    }
}
@media (max-width: 500px) {
    .dash-kpis {
        grid-template-columns: 1fr;
    }
    .dash-bar-row > span:first-child {
        width: 140px;
    }
    .dash-assign {
        max-width: 100%;
    }
}
</style>
