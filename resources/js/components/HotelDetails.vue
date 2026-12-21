<script setup lang="ts">
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import {
    dollars,
    inputCents,
    pastPeriod,
    rateGaps,
    supplementBasis,
    type Hotel,
    type RatePeriod,
    type Supplement,
} from '@/lib/hotelCatalog';
import { category, destroy, index, store } from '@/routes/hotels';
import { index as accounting } from '@/routes/accounting';

const props = defineProps<{
    hotel: Hotel;
    today: string;
    editable: boolean;
    canDelete: boolean;
    canCreateCategory: boolean;
}>();
const initialHotel: Hotel = JSON.parse(JSON.stringify(props.hotel));
initialHotel.rate_periods = initialHotel.rate_periods.map((period) => ({
    ...period,
    rates: { ...period.rates },
}));
const draft = ref(initialHotel);
const details = ref({
    city: props.hotel.city,
    country: props.hotel.country,
    category: props.hotel.category,
    children_policy: props.hotel.children_policy,
});
const errors = ref('');
const saving = ref(false);
const showPast = ref(false);
const deleting = ref(false);
const newRoom = ref('');
const newType = ref('');
const newCapacity = ref<number | null>(null);
const supplementName = ref('');
const basis = ref<keyof typeof supplementBasis>('pp');
const categoryForm = useForm({ category: '' });
const deleteForm = useForm<Record<string, never>>({});
const countries = [
    ...new Set([
        'Egypt',
        'Jordan',
        'Saudi Arabia',
        'UAE',
        'Turkey',
        'Morocco',
        props.hotel.country,
    ]),
];
const stars = [
    ...new Set([
        '3 Stars',
        '4 Stars',
        '5 Stars',
        '5 Stars Deluxe',
        props.hotel.category,
    ]),
];
const gaps = computed(() => rateGaps(draft.value, props.today));
const pastCount = computed(
    () =>
        draft.value.rate_periods.filter((period) =>
            pastPeriod(period, props.today),
        ).length,
);
const groupedPeriods = computed(() => {
    const grouped = new Map<string, { period: RatePeriod; index: number }[]>();
    draft.value.rate_periods.forEach((period, index) => {
        if (showPast.value || !pastPeriod(period, props.today)) {
            const rows = grouped.get(period.room) ?? [];
            rows.push({ period, index });
            grouped.set(period.room, rows);
        }
    });
    return grouped;
});
let queued = false;

function save() {
    queued = true;
    if (saving.value) return;
    const {
        id,
        name,
        city,
        country,
        category,
        children_policy,
        room_categories,
        room_types,
        rate_periods,
        supplements,
    } = draft.value;
    queued = false;
    saving.value = true;
    errors.value = '';
    router.post(
        store.url(),
        {
            id,
            name,
            city,
            country,
            category,
            children_policy,
            room_categories,
            room_types,
            rate_periods,
            supplements,
        },
        {
            preserveScroll: true,
            onError: (messages) => {
                errors.value =
                    Object.values(messages)[0] ??
                    'The hotel could not be saved.';
            },
            onFinish: () => {
                saving.value = false;
                if (queued) save();
            },
        },
    );
}

function saveDetails() {
    Object.assign(draft.value, details.value);
    save();
}

function addRoom() {
    const room = newRoom.value.trim();
    if (!room || draft.value.room_categories.includes(room)) return;
    if (!props.editable) {
        categoryForm.category = room;
        categoryForm.post(category.url(props.hotel.id), {
            preserveScroll: true,
            onSuccess: (page) => {
                draft.value.room_categories = (
                    page.props.hotel as Hotel
                ).room_categories;
                newRoom.value = '';
            },
        });
        return;
    }
    draft.value.room_categories.push(room);
    newRoom.value = '';
    save();
}

function removeRoom(room: string) {
    draft.value.room_categories = draft.value.room_categories.filter(
        (name) => name !== room,
    );
    draft.value.rate_periods = draft.value.rate_periods.filter(
        (period) => period.room !== room,
    );
    save();
}

function addType() {
    const name = newType.value.trim();
    if (
        !name ||
        !newCapacity.value ||
        draft.value.room_types.some(
            (type) => type.name.toLowerCase() === name.toLowerCase(),
        )
    )
        return;
    draft.value.room_types.push({ name, capacity: newCapacity.value });
    newType.value = '';
    newCapacity.value = null;
    save();
}

function removeType(name: string) {
    draft.value.room_types = draft.value.room_types.filter(
        (type) => type.name !== name,
    );
    draft.value.rate_periods.forEach((period) => {
        delete period.rates[name];
    });
    save();
}

function addPeriod(room: string) {
    draft.value.rate_periods.push({
        room,
        season: '',
        ranges: [{ from: '', to: '' }],
        rates: {},
    });
    save();
}

function setRate(period: RatePeriod, type: string, event: Event) {
    period.rates = { ...period.rates, [type]: inputCents(event) };
    save();
}

function addSupplement() {
    if (!supplementName.value.trim()) return;
    draft.value.supplements.push({
        name: supplementName.value.trim(),
        basis: basis.value,
        date: null,
        cost_cents: null,
    });
    supplementName.value = '';
    save();
}

function setSupplementCost(supplement: Supplement, event: Event) {
    supplement.cost_cents = inputCents(event);
    save();
}

function formattedDate(value: string | null | undefined): string {
    return value
        ? new Intl.DateTimeFormat('en-GB', {
              day: 'numeric',
              month: 'short',
              year: 'numeric',
              timeZone: 'UTC',
          }).format(new Date(value))
        : '—';
}
</script>

<template>
    <div>
        <div class="catalog-heading">
            <div>
                <h1>
                    {{ hotel.name }}
                    <span
                        class="sales-badge catalog-badge catalog-stars"
                        style="vertical-align: middle"
                        >{{ hotel.category }}</span
                    >
                </h1>
                <div class="catalog-hint">
                    {{ hotel.city }}, {{ hotel.country }} ·
                    <span v-if="gaps" class="catalog-warning"
                        >{{ gaps }} price period(s) to fix</span
                    ><template v-else>price list complete</template>
                    <template v-if="hotel.usage_count">
                        · used in {{ hotel.usage_count }} quotation
                        {{
                            hotel.usage_count === 1 ? 'line' : 'lines'
                        }}</template
                    >
                </div>
            </div>
            <div class="catalog-actions">
                <Link :href="index()" class="flow-button">All hotels</Link>
                <Link
                    v-if="hotel.vendor_id"
                    :href="
                        accounting({
                            query: { view: 'vendors', vendor: hotel.vendor_id },
                        })
                    "
                    class="flow-button"
                >
                    View vendor
                </Link>
                <template v-if="canDelete && !hotel.usage_count">
                    <template v-if="deleting">
                        <span class="catalog-small catalog-warning"
                            >Remove this hotel and its prices from the catalog?
                            The vendor record will stay.</span
                        >
                        <button
                            type="button"
                            class="flow-button primary catalog-compact"
                            :disabled="deleteForm.processing || saving"
                            @click="deleteForm.delete(destroy.url(hotel.id))"
                        >
                            Remove hotel
                        </button>
                        <button
                            type="button"
                            class="flow-button catalog-neutral catalog-compact"
                            :disabled="deleteForm.processing"
                            @click="
                                deleting = false;
                                deleteForm.clearErrors();
                            "
                        >
                            Cancel
                        </button>
                    </template>
                    <button
                        v-else
                        type="button"
                        class="flow-button catalog-neutral"
                        @click="deleting = true"
                    >
                        Remove from catalog
                    </button>
                </template>
            </div>
        </div>
        <p
            v-if="canDelete && hotel.usage_count"
            class="flow-info catalog-warning"
        >
            This hotel is used in quotations and cannot be removed.
        </p>
        <p
            v-if="
                errors ||
                deleteForm.errors.hotel ||
                categoryForm.errors.category
            "
            role="alert"
            class="flow-info catalog-warning"
        >
            {{
                errors ||
                deleteForm.errors.hotel ||
                categoryForm.errors.category
            }}
        </p>

        <section class="flow-card">
            <header class="catalog-section">
                <h3>1. Hotel details</h3>
                <span class="catalog-hint">name comes from Vendors</span>
            </header>
            <form
                v-if="editable"
                class="flow-body"
                @submit.prevent="saveDetails"
            >
                <div class="catalog-grid catalog-grid-four">
                    <div>
                        <label for="he-city">City</label
                        ><input
                            id="he-city"
                            v-model="details.city"
                            required
                            maxlength="100"
                        />
                    </div>
                    <div>
                        <label for="he-country">Country</label
                        ><select id="he-country" v-model="details.country">
                            <option
                                v-for="country in countries"
                                :key="country"
                                :value="country"
                            >
                                {{ country }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label for="he-stars">Stars</label
                        ><select id="he-stars" v-model="details.category">
                            <option
                                v-for="category in stars"
                                :key="category"
                                :value="category"
                            >
                                {{ category }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label for="he-children">Children by age</label
                        ><input
                            id="he-children"
                            v-model="details.children_policy"
                            maxlength="2000"
                        />
                    </div>
                </div>
                <div style="margin-top: 10px; text-align: right">
                    <button class="flow-button primary catalog-compact">
                        Save details
                    </button>
                </div>
            </form>
            <div v-else class="flow-body catalog-grid catalog-grid-four">
                <div>
                    <div class="catalog-hint">City</div>
                    {{ hotel.city }}
                </div>
                <div>
                    <div class="catalog-hint">Country</div>
                    {{ hotel.country }}
                </div>
                <div>
                    <div class="catalog-hint">Stars</div>
                    {{ hotel.category }}
                </div>
                <div>
                    <div class="catalog-hint">Children by age</div>
                    {{ hotel.children_policy }}
                </div>
            </div>
        </section>

        <section class="flow-card">
            <header class="catalog-section">
                <h3>2. Rooms</h3>
                <span class="catalog-hint"
                    >the rooms in the contract and the room types (SGL / DBL /
                    TRP) with how many people each takes</span
                >
            </header>
            <div class="flow-body catalog-grid catalog-grid-two">
                <div>
                    <p class="catalog-small" style="margin-bottom: 6px">
                        <b>Rooms</b>
                    </p>
                    <span
                        v-for="room in draft.room_categories"
                        :key="room"
                        class="catalog-chip"
                    >
                        {{ room }}
                        <button
                            v-if="editable"
                            type="button"
                            class="catalog-link"
                            :aria-label="`Remove ${room}`"
                            @click="removeRoom(room)"
                        >
                            ×
                        </button>
                    </span>
                    <form
                        v-if="editable || canCreateCategory"
                        class="catalog-add"
                        @submit.prevent="addRoom"
                    >
                        <input
                            v-model="newRoom"
                            required
                            maxlength="100"
                            aria-label="Room category"
                            placeholder="e.g. Executive Room – Patio View"
                        />
                        <button
                            class="flow-button catalog-compact"
                            :disabled="categoryForm.processing"
                        >
                            + Add
                        </button>
                    </form>
                </div>
                <div>
                    <p class="catalog-small" style="margin-bottom: 6px">
                        <b>Room types · capacity</b>
                    </p>
                    <span
                        v-for="type in draft.room_types"
                        :key="type.name"
                        class="catalog-chip"
                    >
                        {{ type.name }} ·
                        <input
                            v-if="editable"
                            v-model.number="type.capacity"
                            type="number"
                            min="1"
                            max="12"
                            required
                            style="width: 50px; padding: 2px 4px"
                            :aria-label="`${type.name} capacity`"
                            @change="save"
                        />
                        <template v-else>{{ type.capacity }}</template> pax
                        <button
                            v-if="editable"
                            type="button"
                            class="catalog-link"
                            :aria-label="`Remove ${type.name}`"
                            @click="removeType(type.name)"
                        >
                            ×
                        </button>
                    </span>
                    <form
                        v-if="editable"
                        class="catalog-add"
                        @submit.prevent="addType"
                    >
                        <input
                            v-model="newType"
                            required
                            maxlength="80"
                            aria-label="Room type"
                            placeholder="e.g. Quad, Family"
                        />
                        <input
                            v-model.number="newCapacity"
                            required
                            type="number"
                            min="1"
                            max="12"
                            aria-label="Room type capacity"
                            placeholder="Pax"
                            style="width: 70px"
                        />
                        <button class="flow-button catalog-compact">
                            + Add
                        </button>
                    </form>
                </div>
            </div>
        </section>

        <section class="flow-card">
            <header class="catalog-section">
                <h3>3. Rates — season, dates and price per person per night</h3>
                <span class="catalog-hint"
                    >like the hotel contract sheet: one line per season and
                    room</span
                >
            </header>
            <div class="flow-body">
                <div class="flow-scroll">
                    <table class="flow-table">
                        <thead>
                            <tr>
                                <th>Room</th>
                                <th>Season</th>
                                <th>Period / dates</th>
                                <th
                                    v-for="type in draft.room_types"
                                    :key="type.name"
                                    class="catalog-number"
                                >
                                    {{ type.name }}
                                    <div class="catalog-rate-pax">
                                        {{ type.capacity }} pax · $ pp
                                    </div>
                                </th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <template
                                v-for="room in draft.room_categories"
                                :key="room"
                            >
                                <tr
                                    v-for="(
                                        { period, index: rowIndex }, groupIndex
                                    ) in groupedPeriods.get(room)"
                                    :key="rowIndex"
                                    :class="{
                                        'catalog-period-start':
                                            groupIndex === 0,
                                    }"
                                >
                                    <td
                                        class="catalog-small"
                                        style="min-width: 110px"
                                    >
                                        <b v-if="groupIndex === 0">{{
                                            room
                                        }}</b>
                                    </td>
                                    <td style="min-width: 150px">
                                        <input
                                            v-if="editable"
                                            v-model="period.season"
                                            aria-label="Season"
                                            maxlength="120"
                                            placeholder="e.g. Summer 2027"
                                            @change="save"
                                        /><b v-else class="catalog-small">{{
                                            period.season
                                        }}</b>
                                    </td>
                                    <td style="min-width: 250px">
                                        <div
                                            v-for="(
                                                range, rangeIndex
                                            ) in period.ranges"
                                            :key="rangeIndex"
                                            class="catalog-dates"
                                        >
                                            <template v-if="editable">
                                                <input
                                                    v-model="range.from"
                                                    type="date"
                                                    aria-label="From date"
                                                    style="width: 128px"
                                                    @change="save"
                                                /><span class="catalog-small"
                                                    >–</span
                                                >
                                                <input
                                                    v-model="range.to"
                                                    type="date"
                                                    aria-label="To date"
                                                    :min="
                                                        range.from || undefined
                                                    "
                                                    style="width: 128px"
                                                    @change="save"
                                                />
                                                <button
                                                    v-if="
                                                        period.ranges.length > 1
                                                    "
                                                    type="button"
                                                    class="catalog-link"
                                                    aria-label="Remove dates"
                                                    @click="
                                                        period.ranges.splice(
                                                            rangeIndex,
                                                            1,
                                                        );
                                                        save();
                                                    "
                                                >
                                                    ×
                                                </button>
                                            </template>
                                            <span v-else class="catalog-small"
                                                >{{ formattedDate(range.from) }}
                                                –
                                                {{
                                                    formattedDate(range.to)
                                                }}</span
                                            >
                                        </div>
                                        <button
                                            v-if="editable"
                                            type="button"
                                            class="catalog-link catalog-small"
                                            @click="
                                                period.ranges.push({
                                                    from: '',
                                                    to: '',
                                                });
                                                save();
                                            "
                                        >
                                            + more dates
                                        </button>
                                    </td>
                                    <td
                                        v-for="type in draft.room_types"
                                        :key="type.name"
                                        class="catalog-number"
                                    >
                                        <input
                                            v-if="editable"
                                            :value="
                                                period.rates[type.name]
                                                    ? Number(
                                                          period.rates[
                                                              type.name
                                                          ],
                                                      ) / 100
                                                    : ''
                                            "
                                            class="catalog-cost"
                                            type="number"
                                            min="0"
                                            step="0.01"
                                            placeholder="—"
                                            style="width: 72px"
                                            :aria-label="`${type.name} rate per person`"
                                            @change="
                                                setRate(
                                                    period,
                                                    type.name,
                                                    $event,
                                                )
                                            "
                                        />
                                        <template v-else>{{
                                            period.rates[type.name]
                                                ? dollars(
                                                      Number(
                                                          period.rates[
                                                              type.name
                                                          ],
                                                      ),
                                                  )
                                                : '—'
                                        }}</template>
                                    </td>
                                    <td>
                                        <button
                                            v-if="editable"
                                            type="button"
                                            class="catalog-delete"
                                            aria-label="Remove period"
                                            @click="
                                                draft.rate_periods.splice(
                                                    rowIndex,
                                                    1,
                                                );
                                                save();
                                            "
                                        >
                                            ×
                                        </button>
                                    </td>
                                </tr>
                                <tr
                                    v-if="!groupedPeriods.get(room)?.length"
                                    class="catalog-period-start"
                                >
                                    <td class="catalog-small">
                                        <b>{{ room }}</b>
                                    </td>
                                    <td
                                        :colspan="draft.room_types.length + 3"
                                        class="catalog-small catalog-warning"
                                    >
                                        No periods yet
                                    </td>
                                </tr>
                                <tr v-if="editable">
                                    <td></td>
                                    <td :colspan="draft.room_types.length + 3">
                                        <button
                                            type="button"
                                            class="flow-button catalog-neutral catalog-compact"
                                            @click="addPeriod(room)"
                                        >
                                            + Add period for {{ room }}
                                        </button>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
                <div style="margin-top: 8px">
                    <button
                        type="button"
                        class="catalog-link catalog-small"
                        @click="showPast = !showPast"
                    >
                        {{
                            showPast
                                ? 'Hide past periods'
                                : `Show past periods (${pastCount})`
                        }}
                    </button>
                </div>
                <div class="catalog-hint" style="margin-top: 6px">
                    Price per person per night, like the hotel contract. A
                    Double for 2 people = 2 × the Double price. Leave a type
                    empty if the hotel doesn't have it.
                </div>
            </div>
        </section>

        <section class="flow-card">
            <header class="catalog-section">
                <h3>4. Supplements</h3>
                <span class="catalog-hint"
                    >gala dinners, view, half board, extra bed…</span
                >
            </header>
            <div class="flow-body">
                <div class="flow-scroll">
                    <table class="flow-table">
                        <thead>
                            <tr>
                                <th>Supplement</th>
                                <th>How it is charged</th>
                                <th>Date</th>
                                <th class="catalog-number">Cost</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(
                                    supplement, supplementIndex
                                ) in draft.supplements"
                                :key="supplementIndex"
                            >
                                <td>
                                    <input
                                        v-if="editable"
                                        v-model="supplement.name"
                                        maxlength="255"
                                        aria-label="Supplement name"
                                        @change="save"
                                    /><b v-else class="catalog-small">{{
                                        supplement.name
                                    }}</b>
                                    <div
                                        v-if="
                                            supplement.year && !supplement.date
                                        "
                                        class="catalog-hint"
                                    >
                                        {{ supplement.year }}
                                    </div>
                                </td>
                                <td>
                                    <select
                                        v-if="editable"
                                        :value="supplement.basis ?? 'pp'"
                                        aria-label="How it is charged"
                                        @change="
                                            supplement.basis = (
                                                $event.target as HTMLSelectElement
                                            )
                                                .value as keyof typeof supplementBasis;
                                            save();
                                        "
                                    >
                                        <option
                                            v-for="(
                                                label, key
                                            ) in supplementBasis"
                                            :key="key"
                                            :value="key"
                                        >
                                            {{ label }}
                                        </option>
                                    </select>
                                    <span v-else class="catalog-small">{{
                                        supplementBasis[
                                            supplement.basis ?? 'pp'
                                        ]
                                    }}</span>
                                </td>
                                <td>
                                    <input
                                        v-if="editable"
                                        v-model="supplement.date"
                                        type="date"
                                        aria-label="Supplement date"
                                        style="width: 140px"
                                        @change="save"
                                    /><template v-else>{{
                                        formattedDate(supplement.date)
                                    }}</template>
                                    <div class="catalog-hint">
                                        {{
                                            supplement.date
                                                ? 'Mandatory — added to stays that include this night'
                                                : 'Optional — Sales ticks it in the quotation'
                                        }}
                                    </div>
                                </td>
                                <td class="catalog-number">
                                    <input
                                        v-if="editable"
                                        :value="
                                            supplement.cost_cents
                                                ? supplement.cost_cents / 100
                                                : ''
                                        "
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        class="catalog-cost"
                                        style="width: 84px"
                                        aria-label="Supplement cost"
                                        @change="
                                            setSupplementCost(
                                                supplement,
                                                $event,
                                            )
                                        "
                                    /><template v-else>{{
                                        dollars(supplement.cost_cents ?? 0)
                                    }}</template>
                                </td>
                                <td>
                                    <button
                                        v-if="editable"
                                        type="button"
                                        class="catalog-delete"
                                        :aria-label="`Remove ${supplement.name}`"
                                        @click="
                                            draft.supplements.splice(
                                                supplementIndex,
                                                1,
                                            );
                                            save();
                                        "
                                    >
                                        ×
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="!draft.supplements.length">
                                <td colspan="5" class="catalog-empty">
                                    No supplements.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <form
                    v-if="editable"
                    class="catalog-add"
                    style="flex-wrap: wrap; margin-top: 10px"
                    @submit.prevent="addSupplement"
                >
                    <input
                        v-model="supplementName"
                        required
                        maxlength="255"
                        aria-label="New supplement"
                        placeholder="New supplement, e.g. Gala dinner, Side Nile view"
                        style="max-width: 280px"
                    />
                    <select
                        v-model="basis"
                        aria-label="New supplement charging basis"
                        style="width: auto"
                    >
                        <option
                            v-for="(label, key) in supplementBasis"
                            :key="key"
                            :value="key"
                        >
                            {{ label }}
                        </option>
                    </select>
                    <button class="flow-button catalog-compact">
                        + Add supplement
                    </button>
                </form>
            </div>
        </section>
    </div>
</template>
