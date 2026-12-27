<script setup lang="ts">
import { index as rolesIndex } from '@/routes/roles';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import { destroy, store, update } from '@/routes/users';
type Account = {
    id: number;
    name: string;
    email: string;
    role: string;
    team: string | null;
    active: boolean;
    can_delete: boolean;
};
const props = defineProps<{
    users: Account[];
    roles: Record<string, string>;
    assignableRoles: Record<string, string>;
}>();
const page = usePage();
const can = (key: string) =>
    (page.props.flow as { permissions: string[] }).permissions.includes(key);
const form = useForm({
    name: '',
    email: '',
    password: '',
    role: Object.keys(props.assignableRoles)[0] ?? '',
    team: '',
});
const editing = ref<number | null>(null);
const edit = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
    role: 'rep',
    team: '',
    active: true,
});
const saved = ref(false);
const deleting = ref<number | null>(null);
const removal = useForm<Record<string, never>>({});
function start(user: Account) {
    editing.value = user.id;
    edit.name = user.name;
    edit.email = user.email;
    edit.reset('password', 'password_confirmation');
    edit.role = user.role;
    edit.team = user.team || '';
    edit.active = user.active;
    edit.clearErrors();
}
function create() {
    form.post(store.url(), {
        onSuccess: () => {
            form.reset();
            saved.value = true;
        },
    });
}
function save() {
    if (editing.value)
        edit.patch(update.url(editing.value), {
            onSuccess: () => {
                editing.value = null;
                saved.value = true;
            },
            onFinish: () => edit.reset('password', 'password_confirmation'),
        });
}
function remove(user: Account) {
    removal.delete(destroy.url(user.id), {
        preserveScroll: true,
        onSuccess: () => {
            deleting.value = null;
            if (editing.value === user.id) {
                editing.value = null;
                edit.reset();
            }
        },
    });
}
</script>
<template>
    <div>
        <Head title="Accounts & Access" />
        <p class="flow-muted">Administration / Accounts</p>
        <h1>Account &amp; Access</h1>
        <div style="display: flex; gap: 8px; margin: 16px 0">
            <span class="flow-button primary">Users</span
            ><Link
                v-if="can('roles.view')"
                :href="rolesIndex()"
                class="flow-button"
                >Roles &amp; Permissions</Link
            >
        </div>

        <section v-if="can('users.create')" class="flow-card">
            <h2>Create account</h2>
            <form class="flow-body" @submit.prevent="create">
                <div class="flow-form">
                    <label
                        >Name<input
                            v-model="form.name"
                            required
                            autocomplete="name" /></label
                    ><label
                        >Email<input
                            v-model="form.email"
                            type="email"
                            required
                            autocomplete="email" /></label
                    ><label
                        >Initial password<input
                            v-model="form.password"
                            type="password"
                            minlength="12"
                            required
                            autocomplete="new-password" /></label
                    ><label
                        >Role<select v-model="form.role">
                            <option
                                v-for="(title, key) in assignableRoles"
                                :key="key"
                                :value="key"
                            >
                                {{ title }}
                            </option>
                        </select></label
                    ><label>Team / agency<input v-model="form.team" /></label>
                </div>
                <p
                    v-for="(error, key) in form.errors"
                    :key="key"
                    class="flow-error"
                >
                    {{ error }}
                </p>
                <button
                    class="flow-button primary"
                    style="margin-top: 16px"
                    :disabled="form.processing"
                >
                    Create account
                </button>
            </form>
        </section>
        <section class="flow-card">
            <h2>Users</h2>
            <div class="flow-scroll">
                <table class="flow-table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Team / agency</th>
                            <th>Status</th>
                            <th>Access</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="user in users" :key="user.id">
                            <td>{{ user.name }}</td>
                            <td>{{ user.email }}</td>
                            <td>{{ roles[user.role] }}</td>
                            <td>{{ user.team || '—' }}</td>
                            <td>{{ user.active ? 'Active' : 'Disabled' }}</td>
                            <td class="account-actions">
                                <button
                                    v-if="
                                        can('users.update') &&
                                        !!assignableRoles[user.role] &&
                                        user.id !== page.props.auth.user.id
                                    "
                                    class="flow-button"
                                    :disabled="edit.processing"
                                    @click="start(user)"
                                >
                                    Edit account</button
                                ><span
                                    v-else-if="
                                        user.id === page.props.auth.user.id
                                    "
                                    class="flow-muted"
                                    >Your account</span
                                >
                                <template v-if="user.can_delete">
                                    <button
                                        v-if="deleting !== user.id"
                                        type="button"
                                        class="flow-button"
                                        :disabled="removal.processing"
                                        @click="
                                            removal.clearErrors();
                                            deleting = user.id;
                                        "
                                    >Delete user</button>
                                    <template v-else>
                                        <span class="flow-muted">Delete this account?</span>
                                        <button
                                            type="button"
                                            class="flow-button primary"
                                            :disabled="removal.processing || edit.processing"
                                            @click="remove(user)"
                                        >Delete</button>
                                        <button
                                            type="button"
                                            class="flow-button"
                                            :disabled="removal.processing"
                                            @click="deleting = null"
                                        >Cancel</button>
                                        <p v-if="removal.errors.user" class="flow-error" role="alert">
                                            {{ removal.errors.user }}
                                        </p>
                                    </template>
                                </template>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
        <section v-if="editing" class="flow-card">
            <h2>Edit account</h2>
            <form class="flow-body" @submit.prevent="save">
                <div class="flow-form">
                    <label>
                        Name
                        <input v-model="edit.name" required autocomplete="name" />
                    </label>
                    <label>
                        Email
                        <input
                            v-model="edit.email"
                            type="email"
                            required
                            autocomplete="email"
                        />
                    </label>
                    <label>
                        New password (optional)
                        <input
                            v-model="edit.password"
                            type="password"
                            minlength="12"
                            autocomplete="new-password"
                        />
                    </label>
                    <label>
                        Confirm new password
                        <input
                            v-model="edit.password_confirmation"
                            type="password"
                            :required="!!edit.password"
                            autocomplete="new-password"
                        />
                    </label>
                </div>
                <p class="flow-muted">
                    A new email address must be verified before the user can
                    access the workspace.
                </p>
                <div class="flow-form">
                    <label
                        >Role<select v-model="edit.role">
                            <option
                                v-for="(title, key) in assignableRoles"
                                :key="key"
                                :value="key"
                            >
                                {{ title }}
                            </option>
                        </select></label
                    ><label>Team / agency<input v-model="edit.team" /></label
                    ><label
                        >Status<select v-model="edit.active">
                            <option :value="true">Active</option>
                            <option :value="false">Disabled</option>
                        </select></label
                    >
                </div>
                <p
                    v-for="(error, key) in edit.errors"
                    :key="key"
                    class="flow-error"
                >
                    {{ error }}
                </p>
                <div style="margin-top: 16px; display: flex; gap: 8px">
                    <button
                        class="flow-button primary"
                        :disabled="edit.processing"
                    >
                        Save account</button
                    ><button
                        type="button"
                        class="flow-button"
                        :disabled="edit.processing"
                        @click="
                            editing = null;
                            edit.reset('password', 'password_confirmation');
                        "
                    >
                        Cancel
                    </button>
                </div>
            </form>
        </section>
    </div>
</template>

<style scoped>
.account-actions > :is(.flow-button, .flow-muted) {
    margin-inline-end: 6px;
}
</style>
