<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import HotelDetails from '@/components/HotelDetails.vue';
import {
    dollars,
    inputCents,
    rateGaps,
    type ActivityRate,
    type Hotel,
} from '@/lib/hotelCatalog';
import { activity, index, show, store } from '@/routes/hotels';
import { index as accounting } from '@/routes/accounting';
import { flow } from '@/routes';
import '../../css/hotels.css';

const props = withDefaults(
    defineProps<{
        hotel?: Hotel;
        hotels?: Hotel[];
        pendingHotels?: { id: number; name: string; country: string | null }[];
        activities?: ActivityRate[];
        today: string;
    }>(),
    { hotels: () => [], pendingHotels: () => [], activities: () => [] },
);

const page = usePage();
const can = (ability: string) =>
    (page.props.flow as { permissions: string[] }).permissions.includes(
        ability,
    );
const tab = computed(() =>
    new URLSearchParams(page.url.split('?')[1]).get('view') === 'activities'
        ? 'activities'
        : 'hotels',
);
const today = computed(() => props.today);
const query = ref('');
const city = ref('');
const adding = ref(false);
const cities = computed(() => [
    ...new Set(props.hotels.map((hotel) => hotel.city)),
]);
const activityCities = computed(() => [
    ...new Set([
        'Cairo',
        'Luxor',
        'Aswan',
        'Amman',
        'Petra',
        ...cities.value,
        ...props.activities.map((row) => row.city),
    ]),
]);
const filtered = computed(() =>
    props.hotels.filter(
        (hotel) =>
            (!city.value || hotel.city === city.value) &&
            `${hotel.name} ${hotel.city}`
                .toLowerCase()
                .includes(query.value.trim().toLowerCase()),
    ),
);
const addHotel = useForm({ name: '', city: '' });
const addActivity = useForm({
    city: 'Cairo',
    name: '',
    cost_cents: null as number | null,
});

function updateActivity(row: ActivityRate, event: Event) {
    router.post(
        activity.url(),
        { city: row.city, name: row.name, cost_cents: inputCents(event) ?? 0 },
        { preserveScroll: true },
    );
}
</script>

<template>
    <div class="hotel-catalog">
        <Head :title="hotel?.name ?? 'Hotels & prices'" />
        <div class="crumbs">
            Dashboard / Operations / Hotels &amp; prices<span v-if="hotel">
                / {{ hotel.name }}</span
            >
        </div>
        <HotelDetails
            v-if="hotel"
            :key="hotel.id"
            :hotel="hotel"
            :today="today"
            :editable="can('hotels.update')"
            :can-delete="can('hotels.delete')"
            :can-create-category="can('hotels.create_category')"
        />
        <template v-else>
            <div class="catalog-heading">
                <div>
                    <h1>Hotels &amp; prices</h1>
                    <div class="catalog-hint">
                        {{
                            can('hotels.update')
                                ? 'You manage the catalog and the price lists.'
                                : 'Read-only for you — managed by Reservation.'
                        }}
                        Sales picks hotels, rooms and activities from here and
                        sees their prices in the quotation.
                    </div>
                </div>
                <Link v-if="can('flow.view')" :href="flow()" class="flow-button"
                    >How it works</Link
                >
            </div>
            <div class="catalog-actions" style="margin-bottom: 14px">
                <Link
                    :href="index()"
                    preserve-state
                    class="flow-button catalog-compact"
                    :class="tab === 'hotels' ? 'primary' : 'catalog-neutral'"
                    >Hotels ({{ hotels.length }})</Link
                >
                <Link
                    :href="index({ query: { view: 'activities' } })"
                    preserve-state
                    class="flow-button catalog-compact"
                    :class="
                        tab === 'activities' ? 'primary' : 'catalog-neutral'
                    "
                    >Activities &amp; tours ({{ activities.length }})</Link
                >
            </div>

            <section v-if="tab === 'activities'" class="flow-card">
                <header class="catalog-section">
                    <h3>Activities &amp; tours — price list</h3>
                    <span class="catalog-hint"
                        >our cost per person · Sales sees it in the
                        quotation</span
                    >
                </header>
                <p
                    v-if="page.props.errors.cost_cents"
                    role="alert"
                    class="flow-body catalog-warning"
                >
                    {{ page.props.errors.cost_cents }}
                </p>
                <div class="flow-scroll">
                    <table class="flow-table">
                        <thead>
                            <tr>
                                <th>City</th>
                                <th>Activity</th>
                                <th class="catalog-number">
                                    Our cost / person
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in activities"
                                :key="row.id"
                                class="catalog-small"
                            >
                                <td>{{ row.city }}</td>
                                <td><b>{{ row.name }}</b></td>
                                <td class="catalog-number">
                                    <input
                                        v-if="can('hotels.update')"
                                        :value="
                                            row.cost_cents
                                                ? row.cost_cents / 100
                                                : ''
                                        "
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        class="catalog-cost"
                                        style="width: 90px"
                                        :aria-label="`Cost per person for ${row.name} in ${row.city}`"
                                        @change="updateActivity(row, $event)"
                                    />
                                    <template v-else>{{
                                        dollars(row.cost_cents)
                                    }}</template>
                                </td>
                            </tr>
                            <tr v-if="!activities.length">
                                <td colspan="3" class="catalog-empty">
                                    No activities yet.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <form
                    v-if="can('hotels.update')"
                    class="flow-body catalog-grid catalog-grid-four"
                    style="border-top: 1px solid #eef0f3"
                    @submit.prevent="
                        addActivity.post(activity.url(), {
                            preserveScroll: true,
                            onSuccess: () =>
                                addActivity.reset('name', 'cost_cents'),
                        })
                    "
                >
                    <div>
                        <label for="activity-city">City</label
                        ><select id="activity-city" v-model="addActivity.city">
                            <option
                                v-for="name in activityCities"
                                :key="name"
                                :value="name"
                            >
                                {{ name }}
                            </option>
                        </select>
                    </div>
                    <div>
                        <label for="activity-name">Activity</label
                        ><input
                            id="activity-name"
                            v-model="addActivity.name"
                            required
                            placeholder="e.g. Felucca ride"
                        />
                    </div>
                    <div>
                        <label for="activity-cost">Our cost / person ($)</label
                        ><input
                            id="activity-cost"
                            type="number"
                            min="0.01"
                            step="0.01"
                            required
                            class="catalog-cost"
                            :value="
                                addActivity.cost_cents === null
                                    ? ''
                                    : addActivity.cost_cents / 100
                            "
                            @input="addActivity.cost_cents = inputCents($event)"
                        />
                    </div>
                    <div style="align-self: end">
                        <button
                            class="flow-button primary"
                            :disabled="addActivity.processing"
                        >
                            + Add
                        </button>
                    </div>
                    <p
                        v-if="addActivity.hasErrors"
                        role="alert"
                        class="catalog-warning"
                    >
                        {{ Object.values(addActivity.errors)[0] }}
                    </p>
                </form>
            </section>

            <template v-else>
                <section class="flow-card">
                    <div class="flow-body catalog-search">
                        <input
                            v-model="query"
                            aria-label="Search hotel or city"
                            placeholder="Search hotel or city…"
                            style="max-width: 260px"
                        />
                        <select
                            v-model="city"
                            aria-label="Filter hotels by city"
                            style="width: auto"
                        >
                            <option value="">All cities</option>
                            <option
                                v-for="name in cities"
                                :key="name"
                                :value="name"
                            >
                                {{ name }}
                            </option>
                        </select>
                        <span class="catalog-hint catalog-search-count"
                            >{{ filtered.length }}
                            {{
                                filtered.length === 1 ? 'hotel' : 'hotels'
                            }}</span
                        >
                        <button
                            v-if="can('hotels.create')"
                            type="button"
                            class="flow-button"
                            :class="adding ? 'catalog-neutral' : 'primary'"
                            @click="adding = !adding"
                        >
                            {{ adding ? 'Close' : '+ Add hotel' }}
                        </button>
                    </div>
                </section>
                <section
                    v-if="can('hotels.create') && adding"
                    class="flow-card"
                >
                    <header class="catalog-section">
                        <h3>Add a hotel</h3>
                        <span class="catalog-hint"
                            >it appears in the quotation dropdown for its city
                            right away</span
                        >
                    </header>
                    <form
                        class="flow-body catalog-grid catalog-grid-four"
                        @submit.prevent="
                            addHotel.post(store.url(), {
                                onSuccess: () => {
                                    adding = false;
                                    addHotel.reset();
                                },
                            })
                        "
                    >
                        <div>
                            <label for="new-hotel">Hotel — from Vendors</label>
                            <select
                                id="new-hotel"
                                v-model="addHotel.name"
                                required
                            >
                                <option value="">
                                    {{
                                        pendingHotels.length
                                            ? 'Choose a hotel…'
                                            : 'No new hotels in Vendors'
                                    }}
                                </option>
                                <option
                                    v-for="vendor in pendingHotels"
                                    :key="vendor.id"
                                    :value="vendor.name"
                                >
                                    {{ vendor.name
                                    }}{{
                                        vendor.country
                                            ? ' · ' + vendor.country
                                            : ''
                                    }}
                                </option>
                            </select>
                            <p
                                v-if="can('accounting.vendors.view')"
                                class="catalog-hint"
                                style="margin-top: 4px"
                            >
                                Not in the list?
                                <Link
                                    :href="
                                        accounting({
                                            query: { view: 'vendors' },
                                        })
                                    "
                                    class="catalog-link"
                                    >Add it in Vendors</Link
                                >
                                as type Hotel first.
                            </p>
                        </div>
                        <div>
                            <label for="new-city">City</label
                            ><input
                                id="new-city"
                                v-model="addHotel.city"
                                list="hotel-cities"
                                required
                                placeholder="e.g. Luxor"
                            />
                            <datalist id="hotel-cities">
                                <option
                                    v-for="name in activityCities"
                                    :key="name"
                                    :value="name"
                                />
                            </datalist>
                        </div>
                        <div style="padding-top: 22px">
                            <button
                                class="flow-button primary"
                                :disabled="addHotel.processing"
                            >
                                + Add hotel
                            </button>
                        </div>
                        <div class="catalog-hint" style="padding-top: 22px">
                            Then the hotel page opens — fill stars, rooms, rates
                            and supplements there.
                        </div>
                        <p
                            v-if="addHotel.hasErrors"
                            role="alert"
                            class="catalog-warning"
                        >
                            {{ Object.values(addHotel.errors)[0] }}
                        </p>
                    </form>
                </section>
                <section class="flow-card flow-scroll">
                    <table class="flow-table">
                        <thead>
                            <tr>
                                <th>Hotel</th>
                                <th>City</th>
                                <th>Stars</th>
                                <th>Rooms</th>
                                <th>Room types</th>
                                <th>Price list</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in filtered" :key="row.id">
                                <td>
                                    <Link
                                        :href="show(row.id)"
                                        class="catalog-link"
                                        style="font-weight: 700"
                                        >{{ row.name }}</Link
                                    >
                                </td>
                                <td class="catalog-small">
                                    {{ row.city }}
                                    <div class="catalog-hint">
                                        {{ row.country }}
                                    </div>
                                </td>
                                <td>
                                    <span
                                        class="sales-badge catalog-badge catalog-stars"
                                        >{{ row.category }}</span
                                    >
                                </td>
                                <td class="catalog-small">
                                    {{ row.room_categories.join(', ') }}
                                </td>
                                <td class="catalog-small">
                                    {{
                                        row.room_types
                                            .map(
                                                ({ name, capacity }) =>
                                                    `${name} (${capacity})`,
                                            )
                                            .join(', ')
                                    }}
                                </td>
                                <td>
                                    <span
                                        class="sales-badge catalog-badge"
                                        :class="
                                            rateGaps(row, today)
                                                ? 'stage-amber'
                                                : 'stage-green'
                                        "
                                        >{{
                                            rateGaps(row, today)
                                                ? `${rateGaps(row, today)} to fix`
                                                : 'Complete'
                                        }}</span
                                    >
                                </td>
                                <td>
                                    <Link
                                        :href="show(row.id)"
                                        class="flow-button catalog-compact"
                                        style="white-space: nowrap"
                                        >{{
                                            can('hotels.update')
                                                ? 'Open & edit'
                                                : 'Open'
                                        }}</Link
                                    >
                                </td>
                            </tr>
                            <tr v-if="!filtered.length">
                                <td colspan="7" class="catalog-empty">
                                    No hotels match.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </section>
            </template>
        </template>
    </div>
</template>
