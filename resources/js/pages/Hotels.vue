<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import FlowGuide from '@/components/FlowGuide.vue';
import { store, category } from '@/routes/hotels';
type Hotel = {
    id: number;
    name: string;
    city: string;
    country: string;
    category: string;
    room_categories: string[];
    children_policy: string;
    supplements: { name: string; year: number }[];
};
defineProps<{ hotels: Hotel[] }>();
const canEdit = (
    usePage().props.flow as { permissions: string[] }
).permissions.includes('editHotels');
const expanded = ref(false);
const rooms = ref('Standard');
const form = useForm({
    id: null as number | null,
    name: '',
    city: '',
    country: 'Egypt',
    category: '5 Stars',
    room_categories: ['Standard'],
    children_policy: '',
    supplements: [] as { name: string; year: number }[],
});
const roomInputs = ref<Record<number, string>>({});
const roomForm = useForm({ category: '' });
function addRoom(h: Hotel) {
    roomForm.category = roomInputs.value[h.id] || '';
    roomForm.post(category.url(h.id), {
        preserveScroll: true,
        onSuccess: () => (roomInputs.value[h.id] = ''),
    });
}
function edit(h: Hotel) {
    form.defaults({
        ...h,
        supplements: JSON.parse(JSON.stringify(h.supplements || [])),
    });
    form.reset();
    rooms.value = h.room_categories.join(', ');
    expanded.value = true;
}
function save() {
    form.room_categories = rooms.value
        .split(',')
        .map((r) => r.trim())
        .filter(Boolean);
    form.post(store.url(), {
        preserveScroll: true,
        onSuccess: () => (expanded.value = false),
    });
}
</script>
<template>
    <div>
        <Head title="Hotels" />
        <p class="flow-muted">Dashboard / Operations / Hotels</p>
        <div class="sales-heading">
            <h1>Hotels</h1>
            <FlowGuide />
        </div>
        <div class="flow-info">
            {{
                canEdit
                    ? 'You manage this catalog.'
                    : 'Read-only for you — managed by Reservation.'
            }}
            Sales picks hotels, room categories and room types from here, so the
            quotation is a dropdown, not free text.
        </div>
        <button
            v-if="canEdit"
            class="flow-button primary catalog-add"
            @click="
                form.reset();
                form.id = null;
                rooms = 'Standard';
                expanded = !expanded;
            "
        >
            + Add hotel
        </button>
        <section v-if="expanded && canEdit" class="flow-card">
            <h2>{{ form.id ? 'Edit hotel' : 'Add a hotel' }}</h2>
            <form class="flow-body" @submit.prevent="save">
                <div class="flow-form">
                    <label>Name<input v-model="form.name" required /></label
                    ><label>City<input v-model="form.city" required /></label
                    ><label
                        >Country<input v-model="form.country" required /></label
                    ><label
                        >Category<input
                            v-model="form.category"
                            required /></label
                    ><label
                        >Room categories (comma separated)<input
                            v-model="rooms"
                            required /></label
                    ><label
                        >Children by age<input v-model="form.children_policy"
                    /></label>
                </div>
                <h3>Supplements (by year)</h3>
                <div
                    v-for="(s, i) in form.supplements"
                    :key="i"
                    class="supplement"
                >
                    <input
                        v-model="s.name"
                        placeholder="Supplement"
                        required
                    /><input
                        v-model.number="s.year"
                        aria-label="Year"
                        type="number"
                        min="2000"
                        max="2200"
                        required
                    /><button
                        type="button"
                        class="flow-button"
                        @click="form.supplements.splice(i, 1)"
                    >
                        ×
                    </button>
                </div>
                <button
                    type="button"
                    class="flow-button"
                    @click="
                        form.supplements.push({
                            name: '',
                            year: new Date().getFullYear(),
                        })
                    "
                >
                    + Add supplement
                </button>
                <p v-for="(e, k) in form.errors" :key="k" class="flow-error">
                    {{ e }}
                </p>
                <div class="catalog-add">
                    <button
                        class="flow-button primary"
                        :disabled="form.processing"
                    >
                        Save changes
                    </button> <button
                        type="button"
                        class="flow-button"
                        @click="expanded = false"
                    >
                        Cancel
                    </button>
                </div>
            </form>
        </section>
        <div class="hotel-grid">
            <article v-for="h in hotels" :key="h.id" class="hotel-card">
                <header>
                    <div>
                        <b>{{ h.name }}</b
                        ><small>{{ h.city }}, {{ h.country }}</small>
                    </div>
                    <span class="chip">{{ h.category }}</span>
                </header>
                <h3>ROOM CATEGORY</h3>
                <span v-for="r in h.room_categories" :key="r" class="chip">{{
                    r
                }}</span>
                <form
                    v-if="canEdit"
                    class="supplement"
                    @submit.prevent="addRoom(h)"
                >
                    <input
                        v-model="roomInputs[h.id]"
                        placeholder="Add room category"
                        required
                        maxlength="100"
                    /><button
                        class="flow-button"
                        :disabled="roomForm.processing"
                    >
                        + Add
                    </button>
                </form>
                <h3>ROOM TYPE · CAPACITY</h3>
                <span
                    v-for="(n, i) in [
                        'Single · 1 pax',
                        'Double · 2 pax',
                        'Twin · 2 pax',
                        'Triple · 3 pax',
                    ]"
                    :key="i"
                    class="chip"
                    >{{ n }}</span
                >
                <h3>CHILDREN BY AGE</h3>
                <p>{{ h.children_policy || '—' }}</p>
                <h3>SUPPLEMENTS (BY YEAR)</h3>
                <span v-for="(s, i) in h.supplements" :key="i" class="chip"
                    >{{ s.name }} · {{ s.year }}</span
                ><small v-if="!h.supplements?.length">None</small
                ><button
                    v-if="canEdit"
                    class="flow-button catalog-add"
                    @click="edit(h)"
                >
                    Edit
                </button>
            </article>
        </div>
        <p v-if="!hotels.length" class="flow-empty">No hotels yet.</p>
        <p v-for="(e, k) in roomForm.errors" :key="k" class="flow-error">
            {{ e }}
        </p>
    </div>
</template>
<style scoped>
.hotel-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 16px;
}
.hotel-card {
    background: white;
    border: 1px solid #e8eaef;
    border-radius: 12px;
    padding: 18px;
    font-size: 12px;
}
.hotel-card header {
    display: flex;
    justify-content: space-between;
    gap: 8px;
}
.hotel-card header b {
    font-size: 15px;
}
.hotel-card small {
    display: block;
    color: #6b7280;
}
.hotel-card h3 {
    font-size: 11px;
    color: #6b7280;
    font-weight: 600;
    margin-top: 14px;
}
.chip {
    display: inline-block;
    background: #f1f3f6;
    border-radius: 5px;
    padding: 3px 7px;
    margin: 3px 4px 0 0;
    font-size: 11px;
}
.supplement {
    display: flex;
    gap: 6px;
    margin-top: 8px;
}
.catalog-add {
    margin: 14px 0;
}
.flow-body h3 {
    margin-top: 14px;
}
@media (max-width: 1100px) {
    .hotel-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
@media (max-width: 650px) {
    .hotel-grid {
        grid-template-columns: 1fr;
    }
}
</style>
