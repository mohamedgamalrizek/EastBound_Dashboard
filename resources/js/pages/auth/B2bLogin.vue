<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { store as staffLogin } from '@/routes/b2b/login';
import { store as partnerLogin } from '@/routes/partner/login';

defineProps<{ staff: boolean }>();
</script>

<template>
    <main class="partner-login">
        <Head :title="staff ? 'FLOW B2B Workspace' : 'FLOW Partner Portal'" />
        <section class="partner-card" aria-labelledby="partner-title">
            <header class="partner-heading">
                <svg
                    width="30"
                    height="30"
                    viewBox="0 0 24 24"
                    aria-hidden="true"
                >
                    <path
                        fill="#a3161e"
                        d="M5 21V5c0-1.7 1.3-3 3-3h11v3.5H9v4.5h8v3.5H9V21z"
                    />
                </svg>
                <div>
                    <h1 id="partner-title">
                        {{
                            staff ? 'FLOW B2B Workspace' : 'FLOW Partner Portal'
                        }}
                    </h1>
                    <p>
                        {{
                            staff
                                ? 'For the B2B sales team'
                                : 'For our B2B travel agencies'
                        }}
                    </p>
                </div>
            </header>
            <Form
                v-bind="staff ? staffLogin.form() : partnerLogin.form()"
                class="partner-form"
                :reset-on-error="['password']"
                :reset-on-success="['password']"
                v-slot="{ errors, processing }"
            >
                <div>
                    <label for="partner-username">Username</label>
                    <input
                        id="partner-username"
                        name="email"
                        type="text"
                        autocomplete="username"
                        required
                        autofocus
                        :aria-invalid="!!errors.email"
                        :aria-describedby="
                            errors.email ? 'partner-login-error' : undefined
                        "
                    />
                </div>
                <div>
                    <label for="partner-password">Password</label>
                    <input
                        id="partner-password"
                        name="password"
                        type="password"
                        autocomplete="current-password"
                        required
                        :aria-invalid="!!errors.password"
                        :aria-describedby="
                            errors.password ? 'partner-login-error' : undefined
                        "
                    />
                </div>
                <p
                    v-if="errors.email || errors.password"
                    id="partner-login-error"
                    class="partner-error"
                    role="alert"
                >
                    {{ errors.email || errors.password }}
                </p>
                <button type="submit" :disabled="processing">
                    {{ processing ? 'Signing in…' : 'Sign in' }}
                </button>
            </Form>
        </section>
    </main>
</template>

<style scoped>
.partner-login {
    min-height: 100vh;
    padding: 40px 16px;
    color-scheme: light;
    background: #f4f5f8;
    color: #1f2433;
    font:
        14px/1.5 Poppins,
        'Segoe UI',
        Roboto,
        Arial,
        sans-serif;
}
.partner-card {
    max-width: 420px;
    margin: 0 auto;
    padding: 28px;
    border: 1px solid #e8eaef;
    border-radius: 12px;
    background: #fff;
}
.partner-heading {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 6px;
}
.partner-heading svg {
    flex: none;
}
.partner-heading h1 {
    font-size: 18px;
    font-weight: 700;
}
.partner-heading p {
    color: #6b7280;
    font-size: 12px;
}
.partner-form {
    display: grid;
    gap: 12px;
    margin-top: 18px;
}
.partner-form label {
    display: block;
    margin-bottom: 2px;
    color: #6b7280;
    font-size: 11px;
    font-weight: 600;
}
.partner-form input {
    width: 100%;
    padding: 7px 9px;
    border: 1px solid #d9dce3;
    border-radius: 8px;
    background: #fff;
    font-size: 16px;
}
.partner-form input:focus-visible,
.partner-form button:focus-visible {
    outline: 2px solid #2563eb;
    outline-offset: 2px;
}
.partner-form button {
    display: inline-flex;
    min-height: 44px;
    align-items: center;
    justify-content: center;
    padding: 8px 15px;
    border: 1px solid transparent;
    border-radius: 999px;
    background: #9f1820;
    color: #fff;
    box-shadow: 0 4px 12px #9f182040;
    font-size: 12.5px;
    font-weight: 600;
    cursor: pointer;
}
.partner-form button:hover {
    background: #86141a;
}
.partner-form button:disabled {
    opacity: 0.45;
    box-shadow: none;
    cursor: not-allowed;
}
.partner-error {
    color: #b91c1c;
    font-size: 13px;
    font-weight: 600;
}
</style>
