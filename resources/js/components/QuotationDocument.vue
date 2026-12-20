<script setup lang="ts">
import { computed } from 'vue';
import { dateAfter, nightsBetween } from '@/lib/tripProgram';

type Room = { category: string; type: string };
type ProgramLine = {
    kind: string;
    city: string;
    name: string;
    date: string;
    end: string;
    rooms: string;
    room_list?: Room[];
    pax: number;
};
type QuotationTrip = {
    id: number;
    name: string;
    email: string;
    phone: string;
    destination: string;
    arrival: string | null;
    departure: string | null;
    adults: number;
    children: number;
    hotel_level: string;
    itinerary?:
        | {
              city: string | null;
              title: string | null;
              description: string | null;
              meals: string | null;
          }[]
        | null;
    program: ProgramLine[] | null;
    travelers?: { name: string; age: number }[] | null;
    price_cents: number;
    notes: string | null;
};

const props = defineProps<{
    trip: QuotationTrip;
    companyName: string;
    issuedAt: string | null;
}>();

const accommodation = computed(() =>
    (props.trip.program ?? []).filter((line) => line.kind === 'hotel'),
);
const activities = computed(() =>
    (props.trip.program ?? []).filter((line) => line.kind !== 'hotel'),
);
const travelers = computed(() =>
    (props.trip.travelers ?? [])
        .map(({ name, age }) =>
            age != null && age < 12 ? `${name} (child, ${age})` : name,
        )
        .join(' · '),
);

const dateFormat = new Intl.DateTimeFormat('en-GB', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    timeZone: 'UTC',
});
const priceFormat = new Intl.NumberFormat('en-US', {
    style: 'currency',
    currency: 'USD',
    minimumFractionDigits: 0,
    maximumFractionDigits: 2,
});
const roomTypes: Record<string, string> = {
    SGL: 'Single',
    DBL: 'Double',
    TWN: 'Twin',
    TRP: 'Triple',
};
function formatDate(value: string | null): string {
    const timestamp = Date.parse(value?.slice(0, 10) ?? '');
    return Number.isFinite(timestamp) ? dateFormat.format(timestamp) : '—';
}

const travelSummary = computed(() => {
    const { arrival, departure, adults, children, hotel_level } = props.trip;
    const nights = nightsBetween(arrival, departure);

    return [
        `${formatDate(arrival)} → ${formatDate(departure)}`,
        Number.isFinite(nights) ? `${nights} nights` : '',
        `${adults} adults, ${children} children`,
        hotel_level,
    ]
        .filter(Boolean)
        .join(' · ');
});
</script>

<template>
    <div class="quotation-document">
        <header>
            <div>
                <h2>{{ companyName }}</h2>
                <div class="quotation-small quotation-muted">
                    Quotation L-{{ trip.id
                    }}<template v-if="issuedAt">
                        · {{ formatDate(issuedAt) }}</template
                    >
                </div>
            </div>
            <div class="quotation-small quotation-client">
                <b>{{ trip.name }}</b><br v-if="trip.email" />{{ trip.email
                }}<br v-if="trip.phone" />{{ trip.phone }}
            </div>
        </header>

        <h3>{{ trip.destination }}</h3>
        <div class="quotation-small">{{ travelSummary }}</div>

        <template v-if="trip.itinerary?.length">
            <h4 class="quotation-itinerary-heading">Day-by-day itinerary</h4>
            <div
                v-for="(day, index) in trip.itinerary"
                :key="index"
                class="quotation-day"
            >
                <div class="quotation-day-label">
                    <b>Day {{ index + 1 }}</b>
                    <div class="quotation-small quotation-muted">
                        {{ formatDate(dateAfter(trip.arrival, index)) }}
                    </div>
                    <div class="quotation-small">{{ day.city }}</div>
                </div>
                <div>
                    <b>{{ day.title }}</b>
                    <div
                        v-if="day.description"
                        class="quotation-small quotation-day-detail"
                    >
                        {{ day.description }}
                    </div>
                    <div
                        v-if="day.meals"
                        class="quotation-small quotation-muted quotation-day-detail"
                    >
                        Meals: {{ day.meals }}
                    </div>
                </div>
            </div>
        </template>

        <template v-if="accommodation.length">
            <h4>Accommodation</h4>
            <table>
                <thead>
                    <tr>
                        <th>City</th>
                        <th>Hotel</th>
                        <th>Check-in</th>
                        <th>Check-out</th>
                        <th>Nights</th>
                        <th>Rooms</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(line, index) in accommodation" :key="index">
                        <td>{{ line.city }}</td>
                        <td>{{ line.name }}</td>
                        <td>{{ formatDate(line.date) }}</td>
                        <td>{{ formatDate(line.end) }}</td>
                        <td>
                            {{
                                Number.isFinite(
                                    nightsBetween(line.date, line.end),
                                )
                                    ? nightsBetween(line.date, line.end)
                                    : '—'
                            }}
                        </td>
                        <td>
                            <template v-if="line.room_list?.length">
                                <div
                                    v-for="(room, roomIndex) in line.room_list"
                                    :key="roomIndex"
                                >
                                    Room {{ roomIndex + 1 }}:
                                    {{ room.category }} ·
                                    {{ roomTypes[room.type] ?? room.type }}
                                </div>
                            </template>
                            <template v-else>{{ line.rooms || '—' }}</template>
                        </td>
                    </tr>
                </tbody>
            </table>
        </template>

        <template v-if="activities.length">
            <h4>Activities &amp; services</h4>
            <table>
                <thead>
                    <tr>
                        <th>City</th>
                        <th>Activity</th>
                        <th>Date</th>
                        <th>Persons</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(line, index) in activities" :key="index">
                        <td>{{ line.city }}</td>
                        <td>{{ line.name }}</td>
                        <td>{{ formatDate(line.date) }}</td>
                        <td>{{ line.pax }}</td>
                    </tr>
                </tbody>
            </table>
        </template>

        <template v-if="travelers">
            <h4>Travelers</h4>
            <div class="quotation-small">{{ travelers }}</div>
        </template>

        <div class="quotation-total">
            <div>
                <b>Total trip price</b>
                <div class="quotation-small">
                    All-inclusive price for the whole program above
                </div>
            </div>
            <span class="quotation-total-price">{{
                priceFormat.format(trip.price_cents / 100)
            }}</span>
        </div>

        <p v-if="trip.notes" class="quotation-small quotation-notes">
            <b>Notes:</b> {{ trip.notes }}
        </p>
    </div>
</template>
