<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { copyText } from '@/lib/clipboard';
import { leadApiKey } from '@/routes/system-settings';
export type LeadIntegration = {
    enabled: boolean;
    version: number;
    rotated_at: string | null;
    endpoint: string;
};
const props = defineProps<{
    integration: LeadIntegration;
    canReveal: boolean;
    canRotate: boolean;
    canRevoke: boolean;
}>();
const keyInput = ref<HTMLInputElement | null>(null);
const enabled = ref(props.integration.enabled),
    version = ref(props.integration.version),
    rotated = ref(props.integration.rotated_at),
    key = ref(''),
    busy = ref(false),
    error = ref(''),
    notice = ref(''),
    show = ref(false),
    confirmation = ref<'generate' | 'revoke' | null>(null);
watch(
    () => props.integration,
    (value) => {
        enabled.value = value.enabled;
        version.value = value.version;
        rotated.value = value.rotated_at;
        key.value = '';
        show.value = false;
    },
);
const endpoint = computed(() =>
    typeof window === 'undefined'
        ? props.integration.endpoint
        : window.location.origin + props.integration.endpoint,
);
async function action(kind: 'generate' | 'reveal' | 'revoke') {
    busy.value = true;
    if (kind !== 'reveal') {
        key.value = '';
        show.value = false;
    }
    error.value = '';
    notice.value = '';
    try {
        const token = document.cookie
            .split('; ')
            .find((row) => row.startsWith('XSRF-TOKEN='))
            ?.slice('XSRF-TOKEN='.length);
        const response = await fetch(leadApiKey.url(), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                ...(token ? { 'X-XSRF-TOKEN': decodeURIComponent(token) } : {}),
            },
            body: JSON.stringify({ action: kind, version: version.value }),
        });
        const data = await response.json();
        if (!response.ok) {
            error.value =
                response.status === 419
                    ? 'Your session expired. Refresh the page and try again.'
                    : Object.values(data.errors || {})
                          .flat()
                          .join(' ') ||
                      data.message ||
                      'The request could not be completed.';
            return;
        }
        enabled.value = data.enabled;
        version.value = data.version;
        rotated.value = data.rotated_at;
        key.value = data.key || '';
        show.value = kind !== 'revoke';
        confirmation.value = null;
        notice.value =
            kind === 'generate'
                ? 'New key generated. The old key is invalid. Copy this key and replace app_key in Postman and every connected website.'
                : kind === 'revoke'
                  ? 'Integration disabled. All keys are now rejected.'
                  : 'Key revealed for this session.';
    } catch {
        error.value = 'Unable to contact the server. Please try again.';
    } finally {
        busy.value = false;
    }
}
async function copy() {
    if (busy.value || !key.value) return;
    const copied = await copyText(key.value);
    if (copied) {
        notice.value =
            'X-App-Key copied. Replace app_key in Postman with this value.';
    } else {
        show.value = true;
        await nextTick();
        keyInput.value?.focus();
        keyInput.value?.select();
        notice.value =
            'Your browser blocked copying. The key is selected — press Ctrl+C or ⌘C.';
    }
}
</script>
<template>
    <section class="flow-card">
        <h2>
            Lead API integration
            <span class="api-status" :class="{ enabled }">{{
                enabled ? 'Enabled' : 'Disabled'
            }}</span>
        </h2>
        <div class="flow-body">
            <p class="flow-muted">
                Connect website forms and external sources to the lead
                assignment queue.
            </p>
            <div class="endpoint"><b>POST</b><code>{{ endpoint }}</code></div>
            <div class="api-summary">
                <span>Authentication: <b>X-App-Key</b></span
                ><span>Body: <b>application/json</b></span
                ><span>Limit: <b>60 requests / minute / IP</b></span>
            </div>
            <div
                v-if="!canReveal && !canRotate && !canRevoke"
                class="flow-info"
            >
                Your role can view the integration status.
            </div>
            <template v-else
                ><label class="api-key"
                    >X-App-Key
                    <div>
                        <input
                            ref="keyInput"
                            :value="
                                key ||
                                (enabled
                                    ? 'A key has been generated'
                                    : 'Generate a key to enable the integration')
                            "
                            :type="key && !show ? 'password' : 'text'"
                            readonly
                            autocomplete="off"
                            spellcheck="false"
                            aria-label="Lead API application key"
                            @focus="
                                ($event.target as HTMLInputElement).select()
                            "
                        /><button
                            v-if="key"
                            type="button"
                            class="flow-button"
                            @click="show = !show"
                        >
                            {{ show ? 'Hide' : 'Show' }}</button
                        ><button
                            v-if="key"
                            type="button"
                            class="flow-button"
                            :disabled="busy"
                            @click="copy"
                        >
                            Copy
                        </button>
                    </div></label
                >
                <div class="api-actions">
                    <button
                        v-if="canReveal && enabled && !key"
                        type="button"
                        class="flow-button"
                        :disabled="busy"
                        @click="action('reveal')"
                    >
                        Reveal current key</button
                    ><button
                        v-if="canRotate"
                        type="button"
                        class="flow-button primary"
                        :disabled="busy"
                        @click="
                            enabled
                                ? (confirmation = 'generate')
                                : action('generate')
                        "
                    >
                        {{
                            busy
                                ? 'Please wait…'
                                : enabled
                                  ? 'Regenerate key'
                                  : 'Generate key'
                        }}</button
                    ><button
                        v-if="canRevoke && enabled"
                        type="button"
                        class="flow-button"
                        :disabled="busy"
                        @click="confirmation = 'revoke'"
                    >
                        Disable integration
                    </button>
                </div>
                <div v-if="confirmation" class="api-confirm">
                    <b>{{
                        confirmation === 'generate'
                            ? 'Replace the current key?'
                            : 'Disable incoming leads?'
                    }}</b>
                    <p>
                        {{
                            confirmation === 'generate'
                                ? 'The old key stops working immediately. Update all connected sources after generating the replacement.'
                                : 'All incoming requests will be rejected until you generate a new key.'
                        }}
                    </p>
                    <button
                        type="button"
                        class="flow-button primary"
                        :disabled="busy"
                        @click="action(confirmation)"
                    >
                        Confirm</button
                    ><button
                        type="button"
                        class="flow-button"
                        :disabled="busy"
                        @click="confirmation = null"
                    >
                        Cancel
                    </button>
                </div>
                <p v-if="notice" class="flow-info" role="status">
                    {{ notice }}
                </p>
                <p v-if="error" class="flow-error" role="alert">{{ error }}</p>
                <p class="flow-muted">
                    Key actions are saved immediately, independently of the Save
                    settings button.
                </p></template
            >
            <p v-if="rotated" class="flow-muted">
                Last key change: {{ new Date(rotated).toLocaleString() }}
            </p>
            <div class="flow-info">
                <b>Connect from your website’s backend.</b> Keep X-App-Key on
                the server, outside public JavaScript. Use HTTPS on your public
                domain.
            </div>
            <h3>How incoming leads are handled</h3>
            <ol>
                <li>The API validates the key and incoming data.</li>
                <li>
                    A new lead enters <b>Assign Leads</b> with no sales owner.
                </li>
                <li>
                    The sales manager assigns the lead and the existing workflow
                    continues.
                </li>
            </ol>
            <p class="flow-muted">
                Every valid request creates a new lead, including repeated
                submissions.
            </p>
        </div>
    </section>
</template>
<style scoped>
.endpoint {
    display: flex;
    gap: 14px;
    align-items: center;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    padding: 16px;
    border-radius: 10px;
    margin: 18px 0;
    overflow-wrap: anywhere;
}
.endpoint > b {
    background: #dcfce7;
    color: #166534;
    padding: 5px 9px;
    border-radius: 5px;
    font-size: 12px;
}
.endpoint code {
    font-size: 13px;
}
.api-status {
    margin-left: auto;
    background: #f1f5f9;
    color: #64748b;
    padding: 4px 10px;
    border-radius: 20px;
    font-size: 12px;
}
.api-status.enabled {
    background: #dcfce7;
    color: #166534;
}
.api-summary,
.api-actions {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    margin: 16px 0;
}
.api-summary {
    font-size: 12px;
    color: #64748b;
}
.api-key {
    display: block;
    font-weight: 600;
    margin-top: 24px;
}
.api-key > div {
    display: flex;
    gap: 8px;
    margin: 8px 0;
}
.api-key input {
    font-family: monospace;
    font-size: 12px;
}
.api-confirm {
    background: #fff7ed;
    padding: 16px;
    border: 1px solid #fed7aa;
    border-radius: 10px;
    margin: 18px 0;
}
.api-confirm p {
    margin: 8px 0;
}
.api-confirm button {
    margin-right: 8px;
}
.flow-info {
    margin: 18px 0;
}
h3 {
    font-weight: 600;
    margin: 18px 0 8px;
}
ol {
    list-style: decimal;
    padding-left: 20px;
    line-height: 2;
}
@media (max-width: 600px) {
    .api-key > div {
        flex-wrap: wrap;
    }
    .api-key input {
        flex-basis: 100%;
    }
}
</style>
