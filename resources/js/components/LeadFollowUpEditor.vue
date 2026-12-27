<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { dateAfter } from '@/lib/tripProgram';
import { update } from '@/routes/trips';

const props = defineProps<{
    tripId: number;
    clientName: string;
    today: string;
    canFollowUp: boolean;
    canMarkLost: boolean;
}>();
const emit = defineEmits<{ saved: [] }>();
const channels = ['Call', 'WhatsApp', 'Email', 'Meeting'];
const outcomes = [
    'Interested — waiting for our quotation',
    'Received the quotation — thinking',
    'Asked for changes',
    'Comparing prices with other companies',
    'Waiting for family / group to decide',
    'Ready to pay',
    'No reply yet',
];
const lostReasons = [
    'Price too high',
    'Booked with another company',
    'No reply from client',
    'Changed travel plans',
    'Budget too low',
    'Dates not available',
    'Other',
];
const followup = useForm({
    action: 'followup',
    channel: channels[0],
    outcome: outcomes[0],
    note: '',
    next_date: dateAfter(props.today, 2),
    next_step: '',
});
const lost = useForm({ action: 'lose', reason: lostReasons[0], note: '' });
const showLost = ref(false);

function saveFollowUp() {
    followup.post(update.url(props.tripId), {
        preserveScroll: true,
        onSuccess: () => {
            followup.resetAndClearErrors();
            emit('saved');
        },
    });
}

function markLost() {
    lost.post(update.url(props.tripId), {
        preserveScroll: true,
        onSuccess: () => {
            showLost.value = false;
            lost.resetAndClearErrors();
            emit('saved');
        },
    });
}
</script>

<template>
    <div>
        <form
            v-if="canFollowUp"
            class="editor editor-grid"
            @submit.prevent="saveFollowUp"
        >
            <label>
                How
                <select v-model="followup.channel">
                    <option v-for="channel in channels" :key="channel">
                        {{ channel }}
                    </option>
                </select>
            </label>
            <label class="outcome-field">
                Where we are with the client
                <select v-model="followup.outcome">
                    <option v-for="outcome in outcomes" :key="outcome">
                        {{ outcome }}
                    </option>
                </select>
            </label>
            <label class="full-width">
                What happened
                <input
                    v-model.trim="followup.note"
                    maxlength="5000"
                    placeholder="e.g. Called her — she wants one night less in Cairo"
                    required
                />
            </label>
            <label>
                Next follow-up
                <input v-model="followup.next_date" type="date" />
            </label>
            <label class="two-columns">
                Next step
                <input
                    v-model.trim="followup.next_step"
                    maxlength="255"
                    placeholder="e.g. Send the updated quotation"
                />
            </label>
            <div class="editor-actions">
                <button
                    type="submit"
                    class="flow-button primary"
                    :disabled="followup.processing || lost.processing"
                >
                    Save follow-up
                </button>
            </div>
            <p
                v-for="(error, key) in followup.errors"
                :key="key"
                class="flow-error full-width"
                role="alert"
            >
                {{ error }}
            </p>
        </form>

        <slot />

        <template v-if="canMarkLost">
            <div v-if="!showLost" class="lost-action">
                <button type="button" @click="showLost = true">
                    Mark as lost…
                </button>
            </div>
            <form v-else class="editor lost-editor" @submit.prevent="markLost">
                <b>Mark {{ clientName }} as lost</b>
                <div class="editor-grid">
                    <label>
                        Reason
                        <select v-model="lost.reason">
                            <option v-for="reason in lostReasons" :key="reason">
                                {{ reason }}
                            </option>
                        </select>
                    </label>
                    <label class="two-columns">
                        Details
                        <input
                            v-model.trim="lost.note"
                            maxlength="5000"
                            placeholder="e.g. Booked with another agency for $300 less"
                            required
                        />
                    </label>
                    <div class="editor-actions">
                        <button
                            type="submit"
                            class="flow-button primary"
                            :disabled="lost.processing || followup.processing"
                        >
                            Mark as lost
                        </button>
                        <button
                            type="button"
                            class="flow-button"
                            :disabled="lost.processing"
                            @click="showLost = false"
                        >
                            Cancel
                        </button>
                    </div>
                    <p
                        v-for="(error, key) in lost.errors"
                        :key="key"
                        class="flow-error full-width"
                        role="alert"
                    >
                        {{ error }}
                    </p>
                </div>
                <p class="flow-muted">
                    It leaves the sales pipeline and goes to the Sales Manager's
                    Lost Leads page, where it can be assigned again.
                </p>
            </form>
        </template>
    </div>
</template>

<style scoped>
.editor {
    margin-bottom: 10px;
    padding: 10px 12px;
    border: 1px solid #e8eaef;
    border-radius: 10px;
    background: #fff;
}
.editor-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 8px;
}
.editor-grid label {
    display: grid;
    gap: 2px;
    color: #6b7280;
    font-size: 11px;
    font-weight: 600;
}
.editor-grid :is(input, select) {
    font-weight: 400;
}
.outcome-field {
    grid-column: span 3;
}
.full-width {
    grid-column: 1 / -1;
}
.two-columns {
    grid-column: span 2;
}
.editor-actions {
    display: flex;
    flex-wrap: wrap;
    align-self: end;
    gap: 6px;
}
.editor .flow-button {
    min-height: 30px;
    padding: 5px 11px;
    font-size: 12px;
    white-space: nowrap;
}
.lost-action {
    margin-top: 6px;
    text-align: right;
}
.lost-action button {
    color: #b91c1c;
    font-size: 12px;
    font-weight: 600;
}
.lost-editor {
    margin-top: 6px;
    border-color: #fecaca;
    background: #fff7f7;
    font-size: 12px;
}
.lost-editor > b {
    display: block;
    margin-bottom: 6px;
}
.lost-editor > p {
    margin-top: 6px;
}
@media (max-width: 720px) {
    .editor-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .outcome-field {
        grid-column: 1 / -1;
    }
}
</style>
