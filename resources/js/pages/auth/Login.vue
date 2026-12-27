<script setup lang="ts">
import { Form, Head, Link, usePage } from '@inertiajs/vue3';
import { store } from '@/routes/login';
import { request } from '@/routes/password';
import { login as partnerLogin } from '@/routes/partner';
const page = usePage();
defineProps<{ status?: string; canResetPassword: boolean }>();
</script>
<template>
    <main class="flow-login">
        <Head title="Sign in" />
        <section class="login-brand">
            <img
                v-if="page.props.system.logo_url"
                :src="page.props.system.logo_url"
                :alt="page.props.system.system_name"
                style="
                    max-width: 230px;
                    max-height: 110px;
                    object-fit: contain;
                    align-self: flex-start;
                "
            /><b v-else>{{ page.props.system.system_name }}</b
            ><span>{{ page.props.system.tagline }}</span>
            <h1>{{ page.props.system.login_heading }}</h1>
            <p>{{ page.props.system.login_description }}</p>
        </section>
        <section class="login-panel">
            <div class="login-box">
                <b class="login-logo">{{ page.props.system.system_name }}</b>
                <h2>Welcome back</h2>
                <p>Sign in to your workspace</p>
                <p v-if="status" role="status">{{ status }}</p>
                <Form
                    v-bind="store.form()"
                    :reset-on-success="['password']"
                    v-slot="{ errors, processing }"
                    ><label for="email">Email address or username</label
                    ><input
                        id="email"
                        name="email"
                        type="text"
                        autocomplete="username"
                        required
                        autofocus
                    /><label for="password">Password</label
                    ><input
                        id="password"
                        name="password"
                        type="password"
                        autocomplete="current-password"
                        required
                    />
                    <p
                        v-for="(error, key) in errors"
                        :key="key"
                        class="login-error"
                    >
                        {{ error }}
                    </p>
                    <div class="login-options">
                        <label
                            ><input name="remember" type="checkbox" value="1" />
                            Remember me</label
                        ><Link v-if="canResetPassword" :href="request()"
                            >Forgot password?</Link
                        >
                    </div>
                    <button :disabled="processing" data-test="login-button">
                        {{ processing ? 'Signing in…' : 'Sign in' }}
                    </button></Form
                >
                <p class="login-help">
                    {{ page.props.system.login_help }}<br /><a
                        v-if="page.props.system.support_email"
                        :href="'mailto:' + page.props.system.support_email"
                        >{{ page.props.system.support_email }}</a
                    >
                </p>
                <Link :href="partnerLogin()" class="login-help">FLOW Partner Portal</Link>
            </div>
        </section>
    </main>
</template>
<style scoped>
.flow-login {
    min-height: 100vh;
    display: grid;
    grid-template-columns: 1fr 1fr;
    background: #f4f5f8;
    color: #1f2433;
    font:
        14px/1.5 'Segoe UI',
        sans-serif;
    color-scheme: light;
}
.login-brand {
    background: linear-gradient(150deg, #a3161e, #650d13);
    color: white;
    padding: 80px 12%;
    display: flex;
    flex-direction: column;
    justify-content: center;
}
.login-brand b {
    font-size: 48px;
    font-style: italic;
    letter-spacing: 4px;
}
.login-brand span {
    font-size: 12px;
    opacity: 0.7;
}
.login-brand h1 {
    font-size: 44px;
    line-height: 1.2;
    font-weight: 600;
    margin: 70px 0 22px;
}
.login-brand p {
    opacity: 0.7;
}
.login-panel {
    display: grid;
    place-items: center;
    padding: 32px;
}
.login-box {
    width: 100%;
    max-width: 420px;
    background: white;
    border: 1px solid #e8eaef;
    border-radius: 16px;
    padding: 36px;
    box-shadow: 0 12px 50px #1f243308;
}
.login-logo {
    color: #a3161e;
    font-size: 26px;
    font-style: italic;
}
.login-box h2 {
    font-size: 25px;
    font-weight: 700;
    margin-top: 24px;
}
.login-box p {
    color: #6b7280;
    margin: 6px 0 24px;
}
.login-box form > label {
    display: block;
    font-weight: 600;
    font-size: 12px;
    margin: 18px 0 6px;
}
.login-box input:not([type='checkbox']) {
    width: 100%;
    border: 1px solid #d9dce3;
    border-radius: 8px;
    padding: 11px;
    background: white;
}
.login-options {
    display: flex;
    justify-content: space-between;
    gap: 8px;
    margin: 20px 0;
    font-size: 11px;
}
.login-options a {
    color: #a3161e;
}
.login-box button {
    background: #9f1820;
    color: white;
    border-radius: 999px;
    width: 100%;
    padding: 12px;
    font-weight: 600;
    cursor: pointer;
}
.login-box button:disabled {
    opacity: 0.5;
}
.login-box .login-error {
    color: #b91c1c;
    margin: 8px 0;
}
.login-box .login-help {
    font-size: 11px;
    text-align: center;
    margin: 24px 0 0;
}
@media (max-width: 800px) {
    .flow-login {
        grid-template-columns: 1fr;
    }
    .login-brand {
        display: none;
    }
}
</style>
