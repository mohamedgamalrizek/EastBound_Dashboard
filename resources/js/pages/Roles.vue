<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { store, update, destroy } from '@/routes/roles';
import { index as usersIndex } from '@/routes/users';
import FlowIcon from '@/components/FlowIcon.vue';
type Role = {
    id: number;
    key: string;
    name: string;
    profile: string;
    description: string | null;
    permissions: string[];
    read_only: boolean;
    system: boolean;
    users_count: number;
    version: number;
};
const props = defineProps<{
    roles: Role[];
    profiles: Record<string, string>;
    templates: Record<string, string[]>;
}>();
const query = ref(''),
    permissionQuery = ref(''),
    editing = ref<number | null>(null),
    open = ref(false),
    confirmSave = ref(false),
    deleting = ref<Role | null>(null);
const form = useForm({
    name: '',
    description: '',
    profile: 'rep',
    permissions: [] as string[],
    read_only: false,
    version: 1,
});
const deletion = useForm({});
const groups: { name: string; items: Record<string, string> }[] = [
    {
        name: 'Sales & CRM',
        items: {
            editProgram: 'Edit trip programs & traveler details',
            clientAccept: 'Record client acceptance',
            editPlan: 'Edit payment plans',
            upload: 'Upload payment proofs',
            seePlan: 'View payment plans',
            approve: 'Approve quotations',
            assign: 'Assign leads',
        },
    },
    {
        name: 'Operations',
        items: {
            book: 'Book hotels & services',
            editHotels: 'Manage hotel catalog',
        },
    },
    {
        name: 'Finance',
        items: {
            seeCost: 'View internal costs',
            seeAcc: 'View accounting pages',
            confirmPay: 'Confirm customer payments',
            payVendor: 'Pay vendors',
            close: 'Close completed trips',
            editExp: 'Manage company expenses',
            editVendors: 'Manage vendors',
        },
    },
    {
        name: 'B2B & Administration',
        items: {
            b2b: 'Manage B2B packages, bookings & partners',
            editSources: 'Manage marketing sources',
            manageUsers: 'Manage users, roles & permissions',
            manageSettings: 'Manage system settings & branding',
        },
    },
];
const visible = computed(() =>
    props.roles.filter((r) =>
        [r.name, r.description, props.profiles[r.profile]]
            .join(' ')
            .toLowerCase()
            .includes(query.value.toLowerCase()),
    ),
);
const available = computed(() => props.templates[form.profile] || []);
const selected = computed(() =>
    props.roles.find((r) => r.id === editing.value),
);
const readPermissions = ['seeCost', 'seePlan', 'seeAcc'];
function preset() {
    form.permissions = [...available.value];
    form.read_only = form.profile === 'ceo';
    if (form.read_only)
        form.permissions = form.permissions.filter((p) =>
            readPermissions.includes(p),
        );
}
function start(r?: Role, copy = false) {
    form.clearErrors();
    editing.value = r && !copy ? r.id : null;
    form.name = r ? (copy ? r.name + ' — copy' : r.name) : '';
    form.description = r?.description || '';
    form.profile = r?.profile || 'rep';
    form.permissions = [...(r?.permissions || props.templates.rep || [])];
    form.read_only = r?.read_only || false;
    form.version = r?.version || 1;
    open.value = true;
    confirmSave.value = false;
    permissionQuery.value = '';
}
function readonlyChanged() {
    if (form.read_only)
        form.permissions = form.permissions.filter((p) =>
            readPermissions.includes(p),
        );
}
function save() {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
            confirmSave.value = false;
        },
    };
    if (editing.value) form.put(update.url(editing.value), options);
    else form.post(store.url(), options);
}
function toggleGroup(items: Record<string, string>) {
    const keys = Object.keys(items).filter(
        (p) =>
            available.value.includes(p) &&
            (!form.read_only || readPermissions.includes(p)),
    );
    const all = keys.every((p) => form.permissions.includes(p));
    form.permissions = all
        ? form.permissions.filter((p) => !keys.includes(p))
        : [...new Set([...form.permissions, ...keys])];
}
const summary = computed(() =>
    form.profile === 'rep'
        ? 'Assigned leads only. Other sales representatives’ files remain private.'
        : form.profile === 'b2b'
          ? 'Partner portal only. Each agency sees its own bookings and selling prices.'
          : form.profile === 'reservation'
            ? 'Operations workspace. Trip access is restricted to sales orders.'
            : form.profile === 'gm' || form.profile === 'ceo'
              ? 'Company-wide workspace across departments.'
              : 'Department workspace: ' + props.profiles[form.profile],
);
</script>
<template>
    <div>
        <Head title="Roles & Permissions" />
        <p class="flow-muted">Account &amp; Access / Roles &amp; Permissions</p>
        <div class="sales-heading">
            <div>
                <h1>Roles &amp; Permissions</h1>
                <p class="flow-muted">
                    Define who can do what. Changes apply to every user assigned
                    to the role.
                </p>
            </div>
            <button class="flow-button primary" @click="start()">
                + Create role
            </button>
        </div>
        <div class="access-tabs">
            <Link :href="usersIndex()" class="flow-button">Users</Link
            ><span class="flow-button primary">Roles &amp; Permissions</span>
        </div>
        <div class="role-metrics">
            <article>
                <small>Roles</small><strong>{{ roles.length }}</strong>
            </article>
            <article>
                <small>Assigned users</small
                ><strong>{{
                    roles.reduce((n, r) => n + r.users_count, 0)
                }}</strong>
            </article>
            <article>
                <small>Custom roles</small
                ><strong>{{ roles.filter((r) => !r.system).length }}</strong>
            </article>
            <article>
                <small>View-only roles</small
                ><strong>{{ roles.filter((r) => r.read_only).length }}</strong>
            </article>
        </div>
        <div class="flow-card flow-body">
            <input
                v-model="query"
                placeholder="Search roles, descriptions or workspaces…"
                aria-label="Search roles"
            />
        </div>
        <div class="role-grid">
            <article
                v-for="r in visible"
                :key="r.id"
                class="flow-card role-card"
            >
                <div class="role-title">
                    <FlowIcon name="brief" />
                    <h2>{{ r.name }}</h2>
                    <span class="sales-badge">{{
                        r.system ? 'System' : 'Custom'
                    }}</span>
                </div>
                <p class="flow-muted">
                    {{ r.description || profiles[r.profile] }}
                </p>
                <div class="role-tags">
                    <span>{{ r.users_count }} users</span
                    ><span>{{ r.permissions.length }} permissions</span
                    ><span v-if="r.read_only">View only</span>
                </div>
                <div class="role-actions">
                    <button class="flow-button primary" @click="start(r)">
                        Edit permissions</button
                    ><button class="flow-button" @click="start(r, true)">
                        Duplicate</button
                    ><button
                        v-if="!r.system"
                        class="flow-button"
                        :disabled="r.users_count > 0"
                        :title="
                            r.users_count
                                ? 'Reassign users before deleting'
                                : ''
                        "
                        @click="deleting = r"
                    >
                        Delete
                    </button>
                </div>
            </article>
        </div>
        <p v-if="!visible.length" class="flow-empty">No matching roles.</p>
        <div v-if="open" class="role-overlay" @click.self="open = false">
            <section
                class="flow-card role-editor"
                role="dialog"
                aria-modal="true"
                aria-label="Role editor"
            >
                <h2>
                    {{ editing ? 'Edit role' : 'Create role'
                    }}<button class="flow-button" @click="open = false">
                        Close
                    </button>
                </h2>
                <form class="flow-body" @submit.prevent="confirmSave = true">
                    <div class="flow-form">
                        <label
                            >Role name<input
                                v-model="form.name"
                                required
                                maxlength="100" /></label
                        ><label
                            >Workspace &amp; data scope<select
                                v-model="form.profile"
                                :disabled="!!editing"
                                @change="preset"
                            >
                                <option
                                    v-for="(label, key) in profiles"
                                    :key="key"
                                    :value="key"
                                >
                                    {{ label }}
                                </option>
                            </select></label
                        >
                    </div>
                    <label
                        >Description<textarea
                            v-model="form.description"
                            rows="2"
                            maxlength="1000"
                            placeholder="Who should use this role?"
                        />
                    </label>
                    <div class="flow-info">
                        {{ summary
                        }}<small
                            >Workspace controls the available screens and data
                            scope. Use General Manager for a cross-department
                            role, then select its permitted actions. To change
                            an existing role’s workspace, duplicate it into a
                            new role.</small
                        >
                    </div>
                    <label class="check"
                        ><input
                            v-model="form.read_only"
                            type="checkbox"
                            :disabled="
                                form.profile === 'ceo' || selected?.key === 'gm'
                            "
                            @change="readonlyChanged"
                        /><b>View only</b
                        ><span class="flow-muted"
                            >Block every data change, even through a direct
                            request.</span
                        ></label
                    >
                    <div class="permission-heading">
                        <h3>
                            Permissions
                            <span>{{ form.permissions.length }} selected</span>
                        </h3>
                        <input
                            v-model="permissionQuery"
                            placeholder="Find a permission…"
                        />
                    </div>
                    <section
                        v-for="group in groups"
                        :key="group.name"
                        class="permission-group"
                    >
                        <h3>
                            {{ group.name
                            }}<button
                                type="button"
                                class="flow-button"
                                @click="toggleGroup(group.items)"
                            >
                                Select / clear group
                            </button>
                        </h3>
                        <div class="permission-grid">
                            <label
                                v-for="(label, key) in group.items"
                                v-show="
                                    String(label)
                                        .toLowerCase()
                                        .includes(permissionQuery.toLowerCase())
                                "
                                :key="key"
                                class="permission"
                                :class="{
                                    unavailable: !available.includes(key),
                                }"
                                ><input
                                    v-model="form.permissions"
                                    type="checkbox"
                                    :value="key"
                                    :disabled="
                                        !available.includes(key) ||
                                        (form.read_only &&
                                            !readPermissions.includes(key))
                                    "
                                /><span
                                    ><b>{{ label }}</b
                                    ><small>{{
                                        !available.includes(key)
                                            ? 'Not available in this workspace'
                                            : readPermissions.includes(key)
                                              ? 'Read access'
                                              : 'Allows data changes'
                                    }}</small></span
                                ></label
                            >
                        </div>
                    </section>
                    <div v-if="selected?.users_count" class="flow-info">
                        Saving changes updates access for
                        <b>{{ selected.users_count }} user(s)</b> assigned to
                        this role.
                    </div>
                    <p
                        v-for="(error, key) in form.errors"
                        :key="key"
                        class="flow-error"
                    >
                        {{ error }}
                    </p>
                    <div v-if="confirmSave" class="save-review">
                        <b>Save these access changes?</b
                        ><span
                            >{{ form.name }} ·
                            {{ form.permissions.length }} permissions ·
                            {{
                                form.read_only
                                    ? 'view only'
                                    : 'selected actions enabled'
                            }}</span
                        ><button
                            type="button"
                            class="flow-button primary"
                            :disabled="form.processing"
                            @click="save"
                        >
                            Confirm &amp; save</button
                        ><button
                            type="button"
                            class="flow-button"
                            @click="confirmSave = false"
                        >
                            Back to editing
                        </button>
                    </div>
                    <button
                        v-else
                        class="flow-button primary"
                        :disabled="form.processing"
                    >
                        Review &amp; save
                    </button>
                </form>
            </section>
        </div>
        <div v-if="deleting" class="role-overlay">
            <section class="flow-card flow-body">
                <h2>Delete {{ deleting.name }}?</h2>
                <p>This custom role has no assigned users.</p>
                <p
                    v-for="(e, k) in deletion.errors"
                    :key="k"
                    class="flow-error"
                >
                    {{ e }}
                </p>
                <div class="role-actions">
                    <button
                        class="flow-button primary"
                        :disabled="deletion.processing"
                        @click="
                            deletion.delete(destroy.url(deleting.id), {
                                onSuccess: () => (deleting = null),
                            })
                        "
                    >
                        Delete role</button
                    ><button class="flow-button" @click="deleting = null">
                        Cancel
                    </button>
                </div>
            </section>
        </div>
    </div>
</template>
<style scoped>
.access-tabs,
.role-actions,
.role-tags {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    margin: 12px 0;
}
.role-metrics {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
    margin: 20px 0;
}
.role-metrics article {
    padding: 20px;
    background: white;
    border: 1px solid #e8eaef;
    border-radius: 12px;
}
.role-metrics small {
    color: #6b7280;
}
.role-metrics strong {
    display: block;
    font-size: 28px;
}
.role-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 16px;
}
.role-card {
    padding: 20px;
}
.role-title {
    display: flex;
    align-items: center;
    gap: 8px;
}
.role-title h2 {
    padding: 0;
    border: 0;
    flex: 1;
    font-size: 16px;
}
.role-tags span {
    background: #f4f5f7;
    padding: 5px 9px;
    border-radius: 6px;
    font-size: 12px;
}
.role-overlay {
    position: fixed;
    inset: 0;
    background: #11182799;
    z-index: 90;
    display: grid;
    place-items: center;
    padding: 24px;
}
.role-editor {
    width: min(1000px, 100%);
    max-height: 92vh;
    overflow: auto;
}
.role-editor > h2,
.permission-group h3,
.permission-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
}
.role-editor .flow-info {
    margin: 16px 0;
}
.flow-info small {
    display: block;
    margin-top: 8px;
}
.check {
    display: flex;
    gap: 10px;
    align-items: center;
}
.check input,
.permission input {
    width: auto;
}
.permission-heading {
    margin: 24px 0 12px;
}
.permission-heading input {
    max-width: 280px;
}
.permission-group {
    border: 1px solid #e5e7eb;
    border-radius: 10px;
    padding: 16px;
    margin: 12px 0;
}
.permission-group h3 {
    font-weight: 600;
    margin-bottom: 12px;
}
.permission-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px;
}
.permission {
    display: flex;
    gap: 10px;
    padding: 10px;
    border-radius: 8px;
    background: #fafafa;
    align-items: center;
}
.permission b {
    font-size: 13px;
    font-weight: 500;
}
.permission small {
    display: block;
    color: #6b7280;
    font-size: 11px;
}
.unavailable {
    opacity: 0.45;
}
.save-review {
    background: #fff7ed;
    padding: 16px;
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    align-items: center;
}
@media (max-width: 1000px) {
    .role-grid {
        grid-template-columns: 1fr 1fr;
    }
}
@media (max-width: 650px) {
    .role-grid,
    .permission-grid {
        grid-template-columns: 1fr;
    }
    .role-metrics {
        grid-template-columns: 1fr 1fr;
    }
    .role-overlay {
        padding: 8px;
    }
}
</style>
