<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import FlowGuide from '@/components/FlowGuide.vue';
import { store, category, destroy } from '@/routes/hotels';
import { index as vendors } from '@/routes/accounting';
type Hotel = {
    id: number;
    name: string;
    city: string;
    country: string;
    category: string;
    room_categories: string[];
    children_policy: string;
    supplements: { name: string; year: number }[];
    usage_count: number;
};
const props = defineProps<{
    hotels: Hotel[];
    pendingHotels: { id: number; name: string; country: string | null }[];
}>();
const page = usePage();
const can = (ability: string) =>
    (page.props.flow as { permissions: string[] }).permissions.includes(
        ability,
    );
const canEdit = computed(() => can('hotels.update'));
const countries = [
    'Egypt',
    'Jordan',
    'Saudi Arabia',
    'UAE',
    'Turkey',
    'Morocco',
];
const stars = ['3 Stars', '4 Stars', '5 Stars', '5 Stars Deluxe'];
const cities = computed(() => [...new Set(props.hotels.map((h) => h.city))]);
const defaults = {
    id: null as number | null,
    name: '',
    city: '',
    country: 'Egypt',
    category: '5 Stars',
    room_categories: [] as string[],
    children_policy: '',
    supplements: [] as { name: string; year: number }[],
};
const form = useForm({ ...defaults });
const editing = useForm({ ...defaults });
const rooms = ref(''),
    supplements = ref(''),
    deleting = ref<number | null>(null);
const roomInputs = ref<Record<number, string>>({});
const supplementInputs = ref<Record<number, string>>({}),
    years = ref<Record<number, number>>({});
const quick = useForm({ ...defaults });
const roomForm = useForm({ category: '' });
const deleteForm = useForm({});
function add() {
    form.room_categories = rooms.value
        .split(',')
        .map((x) => x.trim())
        .filter(Boolean);
    form.supplements = supplements.value
        .split(',')
        .map((x) => x.trim())
        .filter(Boolean)
        .map((x) => {
            const [name, year] = x.split('·').map((v) => v.trim());
            return {
                name,
                year: year ? Number(year) : new Date().getFullYear(),
            };
        });
    form.post(store.url(), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            rooms.value = '';
            supplements.value = '';
        },
    });
}
function edit(h: Hotel) {
    editing.defaults({
        ...h,
        room_categories: [...h.room_categories],
        supplements: JSON.parse(JSON.stringify(h.supplements || [])),
    });
    editing.reset();
    editing.clearErrors();
    deleting.value = null;
}
function save() {
    editing.post(store.url(), {
        preserveScroll: true,
        onSuccess: () => (editing.id = null),
    });
}
function addRoom(h: Hotel) {
    roomForm.category = roomInputs.value[h.id] || '';
    roomForm.post(category.url(h.id), {
        preserveScroll: true,
        onSuccess: () => (roomInputs.value[h.id] = ''),
    });
}
function addSupplement(h: Hotel) {
    quick.defaults({
        ...h,
        supplements: [
            ...(h.supplements || []),
            {
                name: supplementInputs.value[h.id] || '',
                year: years.value[h.id] || new Date().getFullYear(),
            },
        ],
    });
    quick.reset();
    quick.post(store.url(), {
        preserveScroll: true,
        onSuccess: () => (supplementInputs.value[h.id] = ''),
    });
}
function remove(h: Hotel) {
    deleteForm.delete(destroy.url(h.id), {
        preserveScroll: true,
        onSuccess: () => {
            editing.id = null;
            deleting.value = null;
        },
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
        <section v-if="can('hotels.create')" class="flow-card add-card">
            <header>
                <h3>Add a hotel</h3>
                <span
                    >it appears in the quotation dropdown for its city right
                    away</span
                >
            </header>
            <form class="hotel-form" @submit.prevent="add">
                <label
                    >Hotel — from Vendors<select v-model="form.name" required>
                        <option value="">
                            {{
                                pendingHotels.length
                                    ? 'Choose a hotel…'
                                    : 'No new hotels in Vendors'
                            }}
                        </option>
                        <option
                            v-for="v in pendingHotels"
                            :key="v.id"
                            :value="v.name"
                        >
                            {{ v.name }}{{ v.country ? ' · ' + v.country : '' }}
                        </option></select
                    ><small
                        >Not in the list?
                        <Link :href="vendors({ query: { view: 'vendors' } })"
                            >Add it in Vendors</Link
                        >
                        as type Hotel first.</small
                    ></label
                >
                <label
                    >City<input
                        v-model="form.city"
                        list="hotel-cities"
                        placeholder="e.g. Luxor"
                        required /><datalist id="hotel-cities">
                        <option
                            v-for="city in cities"
                            :key="city"
                            :value="city"
                        /></datalist
                ></label>
                <label
                    >Country<select v-model="form.country">
                        <option v-for="c in countries" :key="c">{{ c }}</option>
                    </select></label
                >
                <label
                    >Stars<select v-model="form.category">
                        <option v-for="s in stars" :key="s">{{ s }}</option>
                    </select></label
                >
                <label class="span2"
                    >Room categories — separate with commas<input
                        v-model="rooms"
                        placeholder="e.g. Standard, Nile View, Suite"
                        required
                /></label>
                <label class="span2"
                    >Children by age<input
                        v-model="form.children_policy"
                        placeholder="e.g. 0–5 free · 6–11 pay 50%"
                /></label>
                <label class="span3"
                    >Supplements — optional, “name · year”, separate with
                    commas<input
                        v-model="supplements"
                        placeholder="e.g. Christmas Gala Dinner · 2026, New Year Gala · 2026"
                /></label>
                <div class="submit-cell">
                    <button
                        class="flow-button primary"
                        :disabled="form.processing"
                    >
                        + Add hotel
                    </button>
                </div>
                <p
                    v-for="(error, key) in form.errors"
                    :key="key"
                    class="flow-error span4"
                >
                    {{ error }}
                </p>
            </form>
        </section>
        <div class="hotel-grid">
            <article
                v-for="h in hotels"
                :key="h.id"
                class="hotel-card"
                :class="{ editing: editing.id === h.id }"
            >
                <template v-if="editing.id === h.id && canEdit"
                    ><b>{{ h.name }}</b><small>Name comes from Vendors</small>
                    <form @submit.prevent="save">
                        <div class="edit-fields">
                            <label
                                >City<input
                                    v-model="editing.city"
                                    required /></label
                            ><label
                                >Country<select v-model="editing.country">
                                    <option
                                        v-for="c in [
                                            ...new Set([
                                                ...countries,
                                                h.country,
                                            ]),
                                        ]"
                                        :key="c"
                                    >
                                        {{ c }}
                                    </option>
                                </select></label
                            ><label
                                >Stars<select v-model="editing.category">
                                    <option
                                        v-for="s in [
                                            ...new Set([...stars, h.category]),
                                        ]"
                                        :key="s"
                                    >
                                        {{ s }}
                                    </option>
                                </select></label
                            ><label
                                >Children by age<input
                                    v-model="editing.children_policy"
                            /></label>
                        </div>
                        <h3>ROOM CATEGORY — × to remove</h3>
                        <span
                            v-for="(c, i) in editing.room_categories"
                            :key="i"
                            class="chip"
                            >{{ c }}
                            <button
                                type="button"
                                :aria-label="'Remove ' + c"
                                @click="editing.room_categories.splice(i, 1)"
                            >
                                ×
                            </button></span
                        >
                        <h3>SUPPLEMENTS — × to remove</h3>
                        <span
                            v-for="(s, i) in editing.supplements"
                            :key="i"
                            class="chip"
                            >{{ s.name }} · {{ s.year }}
                            <button
                                type="button"
                                :aria-label="'Remove ' + s.name"
                                @click="editing.supplements.splice(i, 1)"
                            >
                                ×
                            </button></span
                        ><small v-if="!editing.supplements.length">None</small>
                        <p
                            v-for="(error, key) in editing.errors"
                            :key="key"
                            class="flow-error"
                        >
                            {{ error }}
                        </p>
                        <div class="edit-actions">
                            <div
                                v-if="can('hotels.delete') && deleting === h.id"
                            >
                                <span>Delete this hotel?</span
                                ><button
                                    type="button"
                                    class="flow-button primary"
                                    :disabled="deleteForm.processing"
                                    @click="remove(h)"
                                >
                                    Yes, delete</button
                                ><button
                                    type="button"
                                    class="flow-button"
                                    @click="deleting = null"
                                >
                                    No
                                </button>
                            </div>
                            <div v-else>
                                <button
                                    v-if="can('hotels.delete')"
                                    type="button"
                                    class="flow-button"
                                    :disabled="!!h.usage_count"
                                    @click="deleting = h.id"
                                >
                                    Delete hotel</button
                                ><small v-if="h.usage_count"
                                    >used in {{ h.usage_count }} quotation
                                    line(s)</small
                                >
                            </div>
                            <div>
                                <button
                                    type="button"
                                    class="flow-button"
                                    @click="editing.id = null"
                                >
                                    Cancel</button
                                ><button
                                    class="flow-button primary"
                                    :disabled="editing.processing"
                                >
                                    Save
                                </button>
                            </div>
                        </div>
                    </form></template
                >
                <template v-else
                    ><header>
                        <div>
                            <b>{{ h.name }}</b
                            ><small>{{ h.city }}, {{ h.country }}</small>
                        </div>
                        <div>
                            <span class="chip">{{ h.category }}</span
                            ><button
                                v-if="canEdit"
                                class="flow-button"
                                @click="edit(h)"
                            >
                                Edit
                            </button>
                        </div>
                        <button
                            v-if="
                                can('hotels.delete') &&
                                !canEdit &&
                                deleting !== h.id
                            "
                            :disabled="!!h.usage_count"
                            type="button"
                            class="flow-button"
                            @click="deleting = h.id"
                        >
                            Delete
                        </button>
                    </header>
                    <div
                        v-if="
                            can('hotels.delete') &&
                            !canEdit &&
                            deleting === h.id
                        "
                        class="sales-actions"
                    >
                        <button class="flow-button" @click="deleting = null">
                            Cancel
                        </button>
                        <button
                            class="flow-button primary"
                            :disabled="deleteForm.processing"
                            @click="remove(h)"
                        >
                            Confirm delete
                        </button>
                    </div>
                    <h3>ROOM CATEGORY</h3>
                    <span
                        v-for="r in h.room_categories"
                        :key="r"
                        class="chip"
                        >{{ r }}</span
                    >
                    <form
                        v-if="can('hotels.create_category')"
                        class="inline-form"
                        @submit.prevent="addRoom(h)"
                    >
                        <input
                            v-model="roomInputs[h.id]"
                            placeholder="Add room category"
                            required
                        /><button
                            class="flow-button"
                            :disabled="roomForm.processing"
                        >
                            + Add
                        </button>
                    </form>
                    <h3>ROOM TYPE · CAPACITY</h3>
                    <span
                        v-for="r in [
                            'Single · 1 pax',
                            'Double · 2 pax',
                            'Twin · 2 pax',
                            'Triple · 3 pax',
                        ]"
                        :key="r"
                        class="chip"
                        >{{ r }}</span
                    >
                    <h3>CHILDREN BY AGE</h3>
                    <p>{{ h.children_policy || 'Not set yet' }}</p>
                    <h3>SUPPLEMENTS (BY YEAR)</h3>
                    <span v-for="(s, i) in h.supplements" :key="i" class="chip"
                        >{{ s.name }} · {{ s.year }}</span
                    ><small v-if="!h.supplements?.length">None</small>
                    <form
                        v-if="canEdit"
                        class="inline-form"
                        @submit.prevent="addSupplement(h)"
                    >
                        <input
                            v-model="supplementInputs[h.id]"
                            placeholder="Supplement name"
                            required
                        /><input
                            :value="years[h.id] || new Date().getFullYear()"
                            type="number"
                            aria-label="Supplement year"
                            class="year"
                            min="2000"
                            max="2200"
                            @input="
                                years[h.id] = Number(
                                    ($event.target as HTMLInputElement).value,
                                )
                            "
                        /><button
                            class="flow-button"
                            :disabled="quick.processing"
                        >
                            + Add
                        </button>
                    </form></template
                >
            </article>
        </div>
        <p
            v-for="(e, k) in {
                ...roomForm.errors,
                ...quick.errors,
                ...deleteForm.errors,
            }"
            :key="k"
            class="flow-error"
        >
            {{ e }}
        </p>
    </div>
</template>
<style scoped>
.add-card {
    margin: 14px 0;
}
.add-card > header {
    padding: 14px 18px;
    border-bottom: 1px solid #e8eaef;
    display: flex;
    justify-content: space-between;
    gap: 12px;
}
.add-card h3 {
    font-weight: 650;
    font-size: 14px;
}
.add-card header span,
small {
    font-size: 11px;
    color: #6b7280;
}
.hotel-form {
    padding: 18px;
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 14px;
}
.span2 {
    grid-column: span 2;
}
.span3 {
    grid-column: span 3;
}
.span4 {
    grid-column: span 4;
}
label {
    display: flex;
    flex-direction: column;
    gap: 6px;
    font-size: 12px;
    font-weight: 600;
    color: #475569;
}
input,
select {
    border: 1px solid #dce1e8;
    border-radius: 7px;
    padding: 9px 10px;
    font-size: 12px;
    background: white;
    min-width: 0;
    width: 100%;
    font-weight: 400;
}
small {
    display: block;
    font-weight: 400;
}
a {
    color: #2563eb;
}
.submit-cell {
    align-self: end;
}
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
.hotel-card b {
    font-size: 15px;
}
.hotel-card h3 {
    font-size: 11px;
    color: #6b7280;
    font-weight: 650;
    margin-top: 12px;
}
.chip {
    display: inline-block;
    background: #f1f3f6;
    border-radius: 5px;
    padding: 3px 7px;
    margin: 3px 4px 0 0;
    font-size: 11px;
}
.inline-form {
    display: flex;
    gap: 6px;
    margin-top: 6px;
}
.inline-form .year {
    width: 80px;
    flex-shrink: 0;
}
.flow-button {
    white-space: nowrap;
    font-size: 12px;
}
.edit-fields {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px;
    margin-top: 8px;
}
.editing {
    outline: 2px solid #fecaca;
}
.edit-actions {
    display: flex;
    justify-content: space-between;
    gap: 8px;
    margin-top: 12px;
    flex-wrap: wrap;
}
.edit-actions button {
    margin-right: 4px;
}
@media (max-width: 1100px) {
    .hotel-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
@media (max-width: 700px) {
    .hotel-grid,
    .hotel-form {
        grid-template-columns: 1fr;
    }
    .span2,
    .span3,
    .span4 {
        grid-column: auto;
    }
    .add-card > header {
        flex-direction: column;
    }
}
</style>
