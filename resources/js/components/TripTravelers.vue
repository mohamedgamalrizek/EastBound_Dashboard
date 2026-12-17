<script setup lang="ts">
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import FlowIcon from '@/components/FlowIcon.vue';
import { update, passport as passportDownload } from '@/routes/trips';
type Traveler = {
    id: string | null;
    name: string;
    relation: string;
    age: number;
    phone: string;
    nationality: string;
    passport_number: string;
    passport_expiry: string;
    notes: string;
    status?: string;
    has_passport?: boolean;
    passport_name?: string;
};
const props = defineProps<{
    tripId: number;
    departure: string;
    travelers: Traveler[];
    editable: boolean;
    canVerify: boolean;
    canUpload: boolean;
    canDownload: boolean;
}>();
const fields = (t: Traveler) => ({
    id: t.id,
    name: t.name,
    relation: t.relation,
    age: t.age,
    phone: t.phone || '',
    nationality: t.nationality || '',
    passport_number: t.passport_number || '',
    passport_expiry: t.passport_expiry || '',
    notes: t.notes || '',
});
const form = useForm({
    action: 'travelers',
    travelers: props.travelers.map(fields),
});
const operation = useForm({
    action: 'passport',
    traveler: '',
    passport: null as File | null,
});
watch(
    () => props.travelers,
    (rows) => {
        form.travelers = rows.map(fields);
        form.defaults();
    },
);
const verified = computed(
    () => props.travelers.filter((t) => t.status === 'Verified').length,
);
const labelFields = [
    ['phone', 'Phone / WhatsApp'],
    ['nationality', 'Nationality'],
    ['passport_number', 'Passport no.'],
    ['passport_expiry', 'Passport expiry'],
] as const;
function add() {
    form.travelers.push({
        id: null,
        name: '',
        relation: form.travelers.length ? 'Companion' : 'Main client',
        age: 30,
        phone: '',
        nationality: '',
        passport_number: '',
        passport_expiry: '',
        notes: '',
    });
}
function expired(date: string) {
    return (
        !!date &&
        Date.parse(date) < Date.parse(props.departure) + 182 * 86400000
    );
}
function upload(event: Event, id: string) {
    const file = (event.target as HTMLInputElement).files?.[0];
    if (!file) return;
    operation.action = 'passport';
    operation.traveler = id;
    operation.passport = file;
    operation.post(update.url(props.tripId), {
        preserveScroll: true,
        onSuccess: () => operation.reset(),
    });
}
function verify(id: string) {
    operation.action = 'verify';
    operation.traveler = id;
    operation.passport = null;
    operation.post(update.url(props.tripId), { preserveScroll: true });
}
</script>
<template>
    <section class="flow-card">
        <h2>
            2. Travelers &amp; companions<span class="hint traveler-heading"
                ><span
                    class="sales-badge"
                    :class="
                        verified === travelers.length
                            ? 'stage-green'
                            : 'stage-amber'
                    "
                    >{{ verified }}/{{ travelers.length }} passports
                    verified</span
                ><button
                    v-if="editable"
                    type="button"
                    class="flow-button primary"
                    @click="add"
                >
                    <FlowIcon name="plus" :size="14" />Add companion
                </button></span
            >
        </h2>
        <div class="flow-body">
            <p class="flow-muted" style="margin-bottom: 12px">
                <template v-if="editable"
                    >Add every traveler with age, phone, nationality and
                    passport. Ages update the adults / children count
                    automatically. </template
                >Reservation verifies passports before sending rooming lists to
                hotels.
            </p>
            <form
                @submit.prevent="
                    form.post(update.url(tripId), { preserveScroll: true })
                "
            >
                <div class="travelers-grid">
                    <article
                        v-for="(traveler, i) in form.travelers"
                        :key="traveler.id || `new-${i}`"
                        class="traveler-card"
                    >
                        <div class="traveler-top">
                            <span class="traveler-number">{{ i + 1 }}</span
                            ><input
                                v-if="editable"
                                v-model="traveler.name"
                                placeholder="Full name as in passport"
                                required
                                style="flex: 1; font-weight: 700"
                            /><b v-else style="flex: 1">{{ traveler.name }}</b
                            ><span
                                class="sales-badge"
                                :class="
                                    Number(traveler.age) < 12
                                        ? 'stage-amber'
                                        : 'stage-blue'
                                "
                                >{{
                                    Number(traveler.age) < 12
                                        ? 'Child'
                                        : 'Adult'
                                }}</span
                            ><button
                                v-if="canVerify && traveler.id"
                                type="button"
                                class="flow-button"
                                :disabled="operation.processing || form.isDirty"
                                @click="verify(traveler.id)"
                            >
                                {{
                                    travelers[i]?.status === 'Verified'
                                        ? '✓ Verified'
                                        : 'Mark verified'
                                }}</button
                            ><span
                                v-else
                                class="sales-badge"
                                :class="
                                    travelers[i]?.status === 'Verified'
                                        ? 'stage-green'
                                        : 'stage-amber'
                                "
                                >{{ travelers[i]?.status || 'Pending' }}</span
                            ><button
                                v-if="editable && form.travelers.length > 1"
                                type="button"
                                class="traveler-remove"
                                aria-label="Remove traveler"
                                @click="form.travelers.splice(i, 1)"
                            >
                                ×
                            </button>
                        </div>
                        <div class="traveler-fields">
                            <label
                                >Relation<select
                                    v-if="editable"
                                    v-model="traveler.relation"
                                >
                                    <option>Main client</option>
                                    <option>Spouse</option>
                                    <option>Child</option>
                                    <option>Companion</option></select
                                ><b v-else>{{ traveler.relation }}</b></label
                            ><label
                                >Age<input
                                    v-if="editable"
                                    v-model="traveler.age"
                                    type="number"
                                    min="0"
                                    max="110"
                                    required
                                /><b v-else>{{ traveler.age }}</b></label
                            ><label
                                v-for="[key, label] in labelFields"
                                :key="key"
                                >{{ label
                                }}<input
                                    v-if="editable"
                                    v-model="traveler[key]"
                                    :type="
                                        key === 'passport_expiry'
                                            ? 'date'
                                            : 'text'
                                    "
                                /><b v-else>{{ traveler[key] || '—' }}</b
                                ><span
                                    v-if="
                                        key === 'passport_expiry' &&
                                        expired(traveler.passport_expiry)
                                    "
                                    class="flow-error"
                                    >Expires less than 6 months after the
                                    trip</span
                                ></label
                            >
                        </div>
                        <label class="traveler-extra"
                            >Passport copy
                            <div class="sales-actions" style="margin-top: 4px">
                                <a
                                    v-if="
                                        canDownload &&
                                        traveler.id &&
                                        travelers.find(
                                            (t) => t.id === traveler.id,
                                        )?.has_passport
                                    "
                                    :href="
                                        passportDownload.url({
                                            trip: tripId,
                                            traveler: traveler.id,
                                        })
                                    "
                                    class="flow-button"
                                    ><FlowIcon name="clip" :size="14" />{{
                                        travelers.find(
                                            (t) => t.id === traveler.id,
                                        )?.passport_name
                                    }}</a
                                ><span v-else class="flow-muted"
                                    >Not uploaded</span
                                ><label
                                    v-if="canUpload && traveler.id"
                                    class="flow-button"
                                    >{{
                                        travelers.find(
                                            (t) => t.id === traveler.id,
                                        )?.has_passport
                                            ? 'Replace'
                                            : 'Upload passport'
                                    }}<input
                                        type="file"
                                        accept=".pdf,.jpg,.jpeg,.png"
                                        style="display: none"
                                        :disabled="
                                            operation.processing || form.isDirty
                                        "
                                        @change="
                                            upload($event, traveler.id)
                                        " /></label
                                ><span
                                    v-if="
                                        canUpload &&
                                        (!traveler.id || form.isDirty)
                                    "
                                    class="flow-muted"
                                    >Save traveler details before
                                    uploading.</span
                                >
                            </div></label
                        ><label class="traveler-extra"
                            >Special notes (rooming, food allergies, special
                            needs)<input
                                v-if="editable"
                                v-model="traveler.notes"
                                placeholder="e.g. extra bed, vegetarian, wheelchair"
                            /><b v-else>{{ traveler.notes || '—' }}</b></label
                        >
                    </article>
                </div>
                <p v-if="!form.travelers.length" class="flow-empty">
                    No travelers added yet.
                </p>
                <p
                    v-for="(error, key) in form.errors"
                    :key="key"
                    class="flow-error"
                >
                    {{ error }}
                </p>
                <p
                    v-for="(error, key) in operation.errors"
                    :key="key"
                    class="flow-error"
                >
                    {{ error }}
                </p>
                <button
                    v-if="editable && form.travelers.length"
                    class="flow-button primary"
                    style="margin-top: 16px"
                    :disabled="form.processing || operation.processing"
                >
                    Save travelers
                </button>
            </form>
        </div>
    </section>
</template>
<style scoped>
.traveler-heading,
.traveler-top {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}
.travelers-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px;
}
.traveler-card {
    border: 1px solid #e8eaef;
    border-radius: 12px;
    padding: 14px;
    background: #fafbfc;
}
.traveler-number {
    width: 26px;
    height: 26px;
    background: #4f46e5;
    color: #fff;
    border-radius: 50%;
    display: grid;
    place-items: center;
    font-weight: 700;
}
.traveler-fields {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
    margin-top: 10px;
}
.traveler-fields label,
.traveler-extra {
    display: flex;
    flex-direction: column;
    font-size: 11px;
    color: #6b7280;
    gap: 3px;
}
.traveler-fields b,
.traveler-extra b {
    color: #1f2433;
    font-size: 13px;
    font-weight: 600;
}
.traveler-extra {
    margin-top: 10px;
}
.traveler-remove {
    font-size: 22px;
    color: #6b7280;
}
.traveler-top .flow-button {
    font-size: 11px;
    padding: 5px 10px;
}
@media (max-width: 1000px) {
    .travelers-grid {
        grid-template-columns: 1fr;
    }
}
@media (max-width: 500px) {
    .traveler-fields {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
.traveler-top {
    padding-bottom: 10px;
    border-bottom: 1px solid #e9ebf0;
}
.traveler-number {
    font-size: 12px;
    flex: none;
}
</style>
