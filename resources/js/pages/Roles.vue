<script setup lang="ts">
import FlowIcon from '@/components/FlowIcon.vue';
import { destroy, store, update } from '@/routes/roles';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

type Action = { key: string; label: string; read: boolean };
type Row = { key: string; label: string; actions: Action[] };
type Role = {
    id: number;
    key: string;
    name: string;
    description: string | null;
    profile: string;
    grants: string[];
    system: boolean;
    read_only: boolean;
    users_count: number;
    version: number;
    canManage: boolean;
};

const props = defineProps<{
    roles: Role[];
    matrix: Record<string, Row[]>;
    protectedPermissions: string[];
    creatorScope: string;
    availableScopes: Record<string, string>;
}>();
const page = usePage();
const permissions = computed(
    () => (page.props.flow as { permissions: string[] }).permissions,
);
const can = (ability: string) => permissions.value.includes(ability);
const selectedId = ref<number | null>(props.roles[0]?.id ?? null);
const creating = ref(false);
const roleQuery = ref('');
const matrixQuery = ref('');
const activeGroup = ref('');
const selectedOnly = ref(false);
const deleteDialog = ref<HTMLDialogElement | null>(null);
const deleteForm = useForm<{ role?: string }>({});
const selected = computed(() =>
    props.roles.find((role) => role.id === selectedId.value),
);
const knownActions = Object.values(props.matrix).flatMap((rows) =>
    rows.flatMap((row) => row.actions),
);
const visibleRoles = computed(() => {
    const search = roleQuery.value.trim().toLowerCase();
    return props.roles.filter((role) =>
        `${role.name} ${role.description || ''}`.toLowerCase().includes(search),
    );
});

const form = useForm({
    name: '',
    description: '',
    profile: props.creatorScope,
    read_only: false,
    matrix_permissions: [] as string[],
    version: undefined as number | undefined,
});
const editAllowed = computed(() =>
    creating.value
        ? can('roles.create')
        : can('roles.update') && Boolean(selected.value?.canManage),
);
const protectedKeys = computed(() =>
    (!creating.value && selected.value?.key === 'gm') ||
    (!creating.value && selected.value?.key === page.props.auth.user.role_key)
        ? new Set(
              props.protectedPermissions.filter((key) =>
                  selected.value?.grants.includes(key),
              ),
          )
        : new Set<string>(),
);
const readOnlyLocked = computed(
    () =>
        (!creating.value && selected.value?.profile === 'ceo') ||
        protectedKeys.value.size > 0,
);
const selectedKeys = computed(() => new Set(form.matrix_permissions));

function resetEditor(role?: Role) {
    form.defaults({
        name: role?.name || '',
        description: role?.description || '',
        profile: role?.profile || props.creatorScope,
        read_only: role?.read_only ?? false,
        matrix_permissions: [...(role?.grants ?? [])],
        version: role?.version,
    });
    form.resetAndClearErrors();
    activeGroup.value = '';
    matrixQuery.value = '';
    selectedOnly.value = false;
}
watch(
    selected,
    (role) => {
        if (!creating.value) resetEditor(role);
    },
    { immediate: true },
);
function pickRole(role: Role) {
    creating.value = false;
    selectedId.value = role.id;
    resetEditor(role);
}
function newRole() {
    creating.value = true;
    resetEditor();
}
function readOnlyChanged() {
    if (form.read_only) {
        form.matrix_permissions = knownActions
            .filter(
                (action) => action.read && selectedKeys.value.has(action.key),
            )
            .map((action) => action.key);
    }
}
function inScope(action: Action) {
    return form.profile === 'b2b'
        ? /^(partner\.|account\.|dashboard\.view$|notifications\.)/.test(
              action.key,
          )
        : !action.key.startsWith('partner.');
}
function scopeChanged() {
    form.matrix_permissions = knownActions
        .filter(
            (action) => selectedKeys.value.has(action.key) && inScope(action),
        )
        .map((action) => action.key);
}
function blocked(action: Action) {
    return (
        !editAllowed.value ||
        (form.read_only && !action.read) ||
        protectedKeys.value.has(action.key) ||
        (!can(action.key) && page.props.auth.user.role_key !== 'gm') ||
        !inScope(action)
    );
}
function toggle(actions: Action[]) {
    const available = actions.filter((action) => !blocked(action));
    const keys = new Set(form.matrix_permissions);
    const remove = available.every((action) => keys.has(action.key));
    for (const action of available) {
        if (remove) keys.delete(action.key);
        else keys.add(action.key);
    }
    form.matrix_permissions = [...keys];
}
const columns = [
    ['view', 'View'],
    ['create', 'Create'],
    ['update', 'Edit'],
    ['delete', 'Delete'],
] as const;
function cell(row: Row, operation: string) {
    return row.actions.find(
        (action) => action.key === `${row.key}.${operation}`,
    );
}
function otherActions(row: Row) {
    return row.actions.filter(
        (action) =>
            !columns.some(
                ([operation]) => action.key === `${row.key}.${operation}`,
            ),
    );
}
const groups = computed(() => {
    const search = matrixQuery.value.trim().toLowerCase();
    return Object.entries(props.matrix)
        .filter(([group]) => !activeGroup.value || group === activeGroup.value)
        .map(([group, rows]) => ({
            group,
            rows: rows.filter((row) => {
                const text = [
                    group,
                    row.label,
                    row.key,
                    ...row.actions.map((action) => action.label),
                ]
                    .join(' ')
                    .toLowerCase();
                return (
                    text.includes(search) &&
                    (!selectedOnly.value ||
                        row.actions.some((action) =>
                            selectedKeys.value.has(action.key),
                        ))
                );
            }),
        }))
        .filter(({ rows }) => rows.length);
});
function saveRole() {
    if (!editAllowed.value) return;
    if (creating.value) {
        form.post(store.url(), {
            preserveScroll: true,
            onSuccess: () => {
                const role = props.roles.find(
                    (candidate) => candidate.name === form.name,
                );
                if (role) pickRole(role);
            },
        });
    } else if (selected.value) {
        form.put(update.url(selected.value.id), { preserveScroll: true });
    }
}
function removeRole() {
    if (!selected.value) return;
    deleteForm.delete(destroy.url(selected.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            deleteDialog.value?.close();
            const next = props.roles[0];
            if (next) pickRole(next);
            else newRole();
        },
    });
}
</script>

<template>
    <div class="access-studio">
        <Head title="Roles & Permissions" />
        <header class="access-header">
            <div>
                <p>Account &amp; Access</p>
                <h1>Roles &amp; Permissions</h1>
                <span>Set who can open each page and perform each action.</span>
            </div>
            <button
                v-if="can('roles.create')"
                type="button"
                class="flow-button primary"
                @click="newRole"
            >
                <FlowIcon name="plus" :size="16" /> Create role
            </button>
        </header>

        <div class="access-workspace">
            <aside class="access-card roles-directory">
                <div class="access-card-head">
                    <div>
                        <h2>Roles</h2>
                        <p>
                            {{ roles.length }} roles ·
                            {{
                                roles.reduce(
                                    (total, role) => total + role.users_count,
                                    0,
                                )
                            }}
                            users
                        </p>
                    </div>
                </div>
                <div class="roles-search">
                    <input
                        v-model="roleQuery"
                        type="search"
                        placeholder="Search roles"
                        aria-label="Search roles"
                    />
                </div>
                <div class="roles-list">
                    <button
                        v-for="role in visibleRoles"
                        :key="role.id"
                        type="button"
                        class="role-option"
                        :aria-pressed="!creating && selectedId === role.id"
                        @click="pickRole(role)"
                    >
                        <span
                            ><b>{{ role.name }}</b
                            ><small
                                >{{ role.users_count }} users ·
                                {{ role.grants.length }} permissions</small
                            ></span
                        >
                        <small v-if="role.read_only" class="role-pill"
                            >View only</small
                        >
                        <small v-else-if="role.system" class="role-pill"
                            >System</small
                        >
                    </button>
                    <p v-if="!visibleRoles.length" class="access-empty">
                        No matching roles.
                    </p>
                </div>
            </aside>

            <form
                v-if="selected || creating"
                class="access-card role-workspace"
                @submit.prevent="saveRole"
            >
                <header class="access-card-head">
                    <div>
                        <h2>{{ creating ? 'New role' : selected?.name }}</h2>
                        <p>
                            {{
                                creating
                                    ? 'Choose the permissions this role receives.'
                                    : `${selected?.users_count} assigned users`
                            }}
                        </p>
                    </div>
                    <button
                        v-if="
                            selected &&
                            !creating &&
                            !selected.system &&
                            selected.canManage &&
                            !selected.users_count &&
                            can('roles.delete')
                        "
                        type="button"
                        class="flow-button danger"
                        @click="
                            deleteForm.clearErrors();
                            deleteDialog?.showModal();
                        "
                    >
                        Delete role
                    </button>
                </header>

                <section class="role-details" aria-label="Role details">
                    <label
                        >Role name
                        <input
                            v-model="form.name"
                            required
                            maxlength="100"
                            :readonly="!editAllowed"
                    /></label>
                    <label
                        >Description
                        <input
                            v-model="form.description"
                            maxlength="1000"
                            placeholder="What this role is responsible for"
                            :readonly="!editAllowed"
                    /></label>
                    <label
                        v-if="
                            creating && Object.keys(availableScopes).length > 1
                        "
                    >
                        Records visible
                        <select v-model="form.profile" @change="scopeChanged">
                            <option
                                v-for="(label, value) in availableScopes"
                                :key="value"
                                :value="value"
                            >
                                {{ label }}
                            </option>
                        </select>
                    </label>
                    <label class="access-check"
                        ><input
                            v-model="form.read_only"
                            type="checkbox"
                            :disabled="!editAllowed || readOnlyLocked"
                            @change="readOnlyChanged"
                        />
                        View-only role</label
                    >
                </section>

                <section
                    class="matrix-controls"
                    aria-label="Permission filters"
                >
                    <div class="matrix-heading">
                        <h3>Permission matrix</h3>
                        <span
                            >{{ form.matrix_permissions.length }} selected</span
                        >
                    </div>
                    <div class="matrix-filters">
                        <input
                            v-model="matrixQuery"
                            type="search"
                            placeholder="Search pages or actions"
                            aria-label="Search pages or actions"
                        />
                        <select
                            v-model="activeGroup"
                            aria-label="Filter by area"
                        >
                            <option value="">All areas</option>
                            <option v-for="(_, group) in matrix" :key="group">
                                {{ group }}
                            </option>
                        </select>
                        <label class="access-check"
                            ><input v-model="selectedOnly" type="checkbox" />
                            Selected only</label
                        >
                    </div>
                </section>

                <div
                    v-for="{ group, rows } in groups"
                    :key="group"
                    class="matrix-group"
                >
                    <header class="matrix-group-head">
                        <h3>{{ group }}</h3>
                        <button
                            v-if="editAllowed"
                            type="button"
                            class="flow-button"
                            @click="toggle(rows.flatMap((row) => row.actions))"
                        >
                            Toggle area
                        </button>
                    </header>
                    <div class="flow-scroll">
                        <table class="matrix-table">
                            <thead>
                                <tr>
                                    <th scope="col">Page or feature</th>
                                    <th
                                        v-for="[, label] in columns"
                                        :key="label"
                                        scope="col"
                                    >
                                        {{ label }}
                                    </th>
                                    <th scope="col">Additional actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="row in rows" :key="row.key">
                                    <th scope="row">
                                        <b>{{ row.label }}</b>
                                        <button
                                            v-if="editAllowed"
                                            type="button"
                                            class="page-toggle"
                                            :aria-label="
                                                'Toggle all permissions for ' +
                                                row.label
                                            "
                                            @click="toggle(row.actions)"
                                        >
                                            Toggle all
                                        </button>
                                    </th>
                                    <td
                                        v-for="[operation, label] in columns"
                                        :key="operation"
                                        class="matrix-cell"
                                    >
                                        <template v-if="cell(row, operation)">
                                            <input
                                                type="checkbox"
                                                :aria-label="
                                                    label + ' ' + row.label
                                                "
                                                :checked="
                                                    selectedKeys.has(
                                                        cell(row, operation)!
                                                            .key,
                                                    )
                                                "
                                                :disabled="
                                                    blocked(
                                                        cell(row, operation)!,
                                                    )
                                                "
                                                @change="
                                                    toggle([
                                                        cell(row, operation)!,
                                                    ])
                                                "
                                            />
                                        </template>
                                        <span
                                            v-else
                                            class="matrix-dash"
                                            aria-label="Unavailable"
                                            >—</span
                                        >
                                    </td>
                                    <td>
                                        <div class="matrix-extras">
                                            <label
                                                v-for="action in otherActions(
                                                    row,
                                                )"
                                                :key="action.key"
                                                class="access-check"
                                            >
                                                <input
                                                    type="checkbox"
                                                    :checked="
                                                        selectedKeys.has(
                                                            action.key,
                                                        )
                                                    "
                                                    :disabled="blocked(action)"
                                                    @change="toggle([action])"
                                                />
                                                {{ action.label }}
                                            </label>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <p v-if="!groups.length" class="access-empty">
                    No matching permissions.
                </p>
                <ul v-if="form.hasErrors" class="access-errors" role="alert">
                    <li v-for="(error, key) in form.errors" :key="key">
                        {{ error }}
                    </li>
                </ul>
                <footer class="role-footer">
                    <div>
                        <b>{{ form.matrix_permissions.length }} permissions</b
                        ><small v-if="form.isDirty">Unsaved changes</small>
                    </div>
                    <button
                        v-if="editAllowed"
                        class="flow-button primary"
                        :disabled="
                            form.processing ||
                            !form.name.trim() ||
                            (!creating && !form.isDirty)
                        "
                    >
                        {{
                            form.processing
                                ? 'Saving…'
                                : creating
                                  ? 'Create role'
                                  : 'Save permissions'
                        }}
                    </button>
                </footer>
            </form>
            <section v-else class="access-card access-empty">
                Select a role to review its permissions.
            </section>
        </div>

        <dialog ref="deleteDialog" class="access-card access-dialog">
            <h2>Delete {{ selected?.name }}?</h2>
            <p>The role has no assigned users.</p>
            <p v-if="deleteForm.errors.role" class="flow-error">
                {{ deleteForm.errors.role }}
            </p>
            <div>
                <button
                    class="flow-button"
                    type="button"
                    @click="deleteDialog?.close()"
                >
                    Cancel
                </button>
                <button
                    class="flow-button primary"
                    type="button"
                    :disabled="deleteForm.processing"
                    @click="removeRole"
                >
                    Delete role
                </button>
            </div>
        </dialog>
    </div>
</template>

<style scoped>
.access-studio {
    --line: #e7eaf0;
    --ink: #19243a;
    --muted: #637189;
    --accent: #9f1820;
    max-width: var(--flow-content-max-width, 1560px);
    margin-inline: auto;
    color: var(--ink);
}
.access-header {
    display: flex;
    gap: 16px;
    justify-content: space-between;
    align-items: end;
    flex-wrap: wrap;
    margin: 6px 0 22px;
}
.access-header p,
.access-header span,
.access-card-head p,
.role-option small,
.role-footer small {
    color: var(--muted);
    font-size: 12px;
}
.access-header h1 {
    font-size: clamp(28px, 4vw, 39px);
    font-weight: 700;
    line-height: 1.2;
    letter-spacing: -0.04em;
    margin: 4px 0;
}
.access-workspace {
    display: grid;
    grid-template-columns: minmax(190px, 238px) minmax(0, 1fr);
    gap: 16px;
    align-items: start;
}
.access-card {
    border: 1px solid var(--line);
    background: white;
    border-radius: 12px;
    min-width: 0;
}
.access-card-head {
    padding: 15px 18px;
    display: flex;
    justify-content: space-between;
    gap: 12px;
    align-items: center;
    border-bottom: 1px solid var(--line);
}
.access-card-head h2,
.access-dialog h2 {
    font-size: 16px;
    font-weight: 700;
}
.roles-search {
    padding: 10px 10px 4px;
}
.roles-list {
    padding: 5px;
    max-height: 65vh;
    overflow: auto;
}
.role-option {
    padding: 10px 8px;
    display: flex;
    align-items: start;
    justify-content: space-between;
    gap: 5px;
    width: 100%;
    text-align: left;
    border-radius: 8px;
    border-left: 3px solid transparent;
    overflow-wrap: anywhere;
}
.role-option:hover {
    background: #f5f7fa;
}
.role-option[aria-pressed='true'] {
    background: #fdf0f1;
    border-left-color: var(--accent);
    color: var(--accent);
}
.role-option b,
.role-option span small,
.role-footer small {
    display: block;
}
.role-option b {
    font-size: 12.5px;
}
.role-pill {
    border-radius: 20px;
    padding: 2px 6px;
    background: #edf0f5;
    white-space: nowrap;
    font-size: 9px !important;
}
.role-details {
    display: grid;
    grid-template-columns: 1fr 1.5fr;
    gap: 10px;
    padding: 15px 18px;
}
.role-details label {
    font-size: 12px;
    font-weight: 600;
}
.role-details label:not(.access-check) {
    display: grid;
    gap: 4px;
}
.access-check {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    white-space: nowrap;
    font-size: 12px;
}
.access-studio input[type='checkbox'] {
    width: 15px;
    height: 15px;
    padding: 0;
    accent-color: var(--accent);
    cursor: pointer;
}
.access-studio input[type='checkbox']:disabled {
    cursor: default;
    opacity: 0.55;
}
.matrix-controls {
    padding: 14px 18px;
    border-block: 1px solid var(--line);
    background: #f8fafc;
}
.matrix-heading,
.matrix-filters,
.matrix-group-head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
}
.matrix-heading h3,
.matrix-group h3 {
    font-weight: 700;
}
.matrix-heading span {
    color: var(--muted);
    font-size: 11px;
}
.matrix-filters {
    margin-top: 8px;
}
.matrix-filters input[type='search'],
.matrix-filters select {
    width: auto;
    flex: 1 1 150px;
    min-width: 135px;
}
.matrix-group-head {
    padding: 9px 18px;
    justify-content: space-between;
    background: #f8fafc;
    border-bottom: 1px solid var(--line);
}
.matrix-group + .matrix-group {
    border-top: 1px solid var(--line);
}
.matrix-group-head .flow-button {
    min-height: 27px;
    padding: 3px 9px;
    font-size: 11px;
}
.matrix-table {
    border-collapse: collapse;
    width: 100%;
    min-width: 565px;
}
.matrix-table th,
.matrix-table td {
    padding: 8px 7px;
    vertical-align: middle;
}
.matrix-table thead th {
    color: var(--muted);
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: 0.04em;
}
.matrix-table th:first-child {
    text-align: left;
    min-width: 134px;
    padding-left: 18px;
}
.matrix-table th:last-child {
    text-align: left;
}
.matrix-table th[scope='row'] {
    font-size: 12px;
}
.matrix-table tr + tr,
.matrix-table tbody {
    border-top: 1px solid #f0f2f6;
}
.matrix-table tbody tr:hover {
    background: #fbfcff;
}
.matrix-cell {
    text-align: center;
    width: 54px;
}
.matrix-dash {
    color: #a5adba;
}
.matrix-extras {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 5px 9px;
}
.matrix-extras label {
    font-size: 10.5px;
}
.page-toggle {
    display: block;
    color: var(--accent);
    font-weight: 500;
    font-size: 10px;
    margin-top: 2px;
}
.role-footer {
    position: sticky;
    bottom: 0;
    z-index: 2;
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 12px 18px;
    border-top: 1px solid var(--line);
    border-radius: 0 0 12px 12px;
    background: #fff;
    box-shadow: 0 -5px 12px #19243a09;
}
.role-footer b {
    font-size: 12px;
}
.access-empty,
.access-errors {
    padding: 15px 18px;
    color: var(--muted);
}
.access-errors {
    color: #a11821;
    background: #fff1f2;
}
.access-dialog {
    margin: auto;
    width: min(440px, calc(100% - 26px));
    padding: 20px;
}
.access-dialog::backdrop {
    background: var(--flow-backdrop, #650d1373);
}
.access-dialog p {
    margin: 8px 0;
}
.access-dialog > div {
    display: flex;
    justify-content: flex-end;
    gap: 8px;
    margin-top: 14px;
}
.danger {
    color: #991b1b;
}
@media (max-width: 820px) {
    .access-workspace {
        grid-template-columns: minmax(0, 1fr);
    }
    .roles-list {
        max-height: 190px;
    }
}
@media (max-width: 520px) {
    .role-details {
        grid-template-columns: 1fr;
    }
}
</style>
