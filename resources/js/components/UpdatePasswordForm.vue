<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import PasswordInput from '@/components/PasswordInput.vue';

const props = defineProps<{ passwordRules: string }>();
</script>

<template>
    <section class="flow-card">
        <h2>Update password</h2>
        <Form
            v-bind="SecurityController.update.form()"
            :options="{
                preserveScroll: true,
            }"
            reset-on-success
            :reset-on-error="[
                'password',
                'password_confirmation',
                'current_password',
            ]"
            class="flow-body space-y-4"
            v-slot="{ errors, processing }"
        >
            <div class="flow-form">
                <div class="grid gap-2">
                    <label for="current_password">Current password</label>
                    <PasswordInput
                        id="current_password"
                        name="current_password"
                        class="block w-full"
                        autocomplete="current-password"
                        placeholder="Current password"
                    />
                    <p v-if="errors.current_password" class="flow-error">
                        {{ errors.current_password }}
                    </p>
                </div>

                <div class="grid gap-2">
                    <label for="password">New password</label>
                    <PasswordInput
                        id="password"
                        name="password"
                        class="block w-full"
                        autocomplete="new-password"
                        placeholder="New password"
                        :passwordrules="props.passwordRules"
                    />
                    <p v-if="errors.password" class="flow-error">
                        {{ errors.password }}
                    </p>
                </div>

                <div class="grid gap-2">
                    <label for="password_confirmation">Confirm password</label>
                    <PasswordInput
                        id="password_confirmation"
                        name="password_confirmation"
                        class="block w-full"
                        autocomplete="new-password"
                        placeholder="Confirm password"
                        :passwordrules="props.passwordRules"
                    />
                    <p v-if="errors.password_confirmation" class="flow-error">
                        {{ errors.password_confirmation }}
                    </p>
                </div>
            </div>

            <button
                class="flow-button primary"
                :disabled="processing"
                data-test="update-password-button"
            >
                Save password
            </button>
        </Form>
    </section>
</template>
