<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeleteUser from '@/components/DeleteUser.vue';
import UpdatePasswordForm from '@/components/UpdatePasswordForm.vue';
import { Input } from '@/components/ui/input';
import { send } from '@/routes/verification';

defineProps<{ passwordRules: string }>();

const page = usePage();
const can = (key: string) =>
    (page.props.flow as { permissions: string[] }).permissions.includes(key);
const user = computed(() => page.props.auth.user);
</script>

<template>
    <div>
        <Head title="Profile settings" />

        <section class="flow-card">
            <h2>Profile</h2>
            <Form
                v-bind="ProfileController.update.form()"
                class="flow-body space-y-4"
                v-slot="{ errors, processing }"
            >
                <div class="flow-form">
                    <label for="name">
                        Name
                        <Input
                            id="name"
                            name="name"
                            :default-value="user.name"
                            :readonly="!can('account.profile.update')"
                            required
                            autocomplete="name"
                        />
                        <span v-if="errors.name" class="flow-error">{{
                            errors.name
                        }}</span>
                    </label>
                    <label for="email">
                        Email address
                        <Input
                            id="email"
                            type="email"
                            name="email"
                            :default-value="user.email"
                            :readonly="!can('account.profile.update')"
                            required
                            autocomplete="username"
                        />
                        <span v-if="errors.email" class="flow-error">{{
                            errors.email
                        }}</span>
                    </label>
                </div>

                <div
                    v-if="page.props.mustVerifyEmail && !user.email_verified_at"
                    class="flow-info"
                >
                    <p>Your email address is unverified.</p>
                    <Link :href="send()" as="button" class="flow-button">
                        Resend verification email
                    </Link>
                    <p
                        v-if="page.props.status === 'verification-link-sent'"
                        role="status"
                    >
                        A new verification link has been sent to your email
                        address.
                    </p>
                </div>

                <button
                    v-if="can('account.profile.update')"
                    class="flow-button primary"
                    :disabled="processing"
                    data-test="update-profile-button"
                >
                    Save profile
                </button>
            </Form>
        </section>

        <UpdatePasswordForm
            v-if="user.email_verified_at && can('account.security.update')"
            :password-rules="passwordRules"
        />

        <DeleteUser v-if="can('account.profile.delete')" />
    </div>
</template>
