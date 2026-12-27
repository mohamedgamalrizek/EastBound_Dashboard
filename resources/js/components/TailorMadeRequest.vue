<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { tailorMade } from '@/routes/b2b';
import DestinationPicker from './DestinationPicker.vue';
import BookingTravelers, { type Traveler } from './BookingTravelers.vue';
const emit = defineEmits<{ close: [] }>();
const form = useForm({
    check_in: '',
    adults: 2,
    children: 0,
    singles: 0,
    nationality: '',
    notes: '',
    travelers: [] as Traveler[],
    tailor_made: {
        title: '',
        destination: '',
        days: 8,
        nights: 7,
        hotel: '5 stars',
        budget_cents: 0,
        services: ['Hotels', 'Airport transfers', 'Tour guide'],
        program: '',
    },
});
const minDate = new Date(
    Date.now() + usePage().props.system.booking_notice_days * 86400000,
)
    .toISOString()
    .slice(0, 10);
const checkout = computed(() =>
    form.check_in
        ? new Date(
              Date.parse(form.check_in) + form.tailor_made.nights * 86400000,
          )
              .toISOString()
              .slice(0, 10)
        : '—',
);
function submit() {
    form.transform((data) => ({
        ...data,
        nationality: data.travelers[0]?.nationality || '',
    })).post(tailorMade.url(), { onSuccess: () => emit('close') });
}
</script>
<template>
    <div class="tm-overlay" @click.self="emit('close')">
        <section
            class="flow-card tm-modal"
            role="dialog"
            aria-modal="true"
            aria-label="Tailor-made request"
        >
            <h2>
                Tailor-made request<button
                    class="flow-button"
                    @click="emit('close')"
                >
                    Close
                </button>
            </h2>
            <form class="flow-body" @submit.prevent="submit">
                <p class="flow-muted">
                    Tell us what your clients need — our team prices it and
                    sends you the confirmation here.
                </p>
                <h3>The trip</h3>
                <div class="flow-form">
                    <label
                        >Trip name (optional)<input
                            v-model="form.tailor_made.title"
                            placeholder="e.g. Egypt honeymoon 10 days" /></label
                    ><label
                        >Days<input
                            v-model.number="form.tailor_made.days"
                            type="number"
                            min="1"
                            max="60"
                            required
                            @change="
                                form.tailor_made.nights = Math.max(
                                    0,
                                    form.tailor_made.days - 1,
                                )
                            " /></label
                    ><label
                        >Nights<input
                            v-model.number="form.tailor_made.nights"
                            type="number"
                            min="0"
                            :max="form.tailor_made.days - 1"
                            required
                    /></label>
                </div>
                <DestinationPicker v-model="form.tailor_made.destination" />
                <div class="flow-form">
                    <label
                        >Hotel category<select v-model="form.tailor_made.hotel">
                            <option
                                v-for="h in [
                                    '3 stars',
                                    '4 stars',
                                    '5 stars',
                                    '5 stars deluxe',
                                    'Mixed — as suggested',
                                ]"
                                :key="h"
                            >
                                {{ h }}
                            </option>
                        </select></label
                    ><label
                        >Budget per person — optional ($)<input
                            type="number"
                            min="0"
                            step="0.01"
                            :value="form.tailor_made.budget_cents / 100"
                            @input="
                                form.tailor_made.budget_cents = Math.round(
                                    Number(
                                        ($event.target as HTMLInputElement)
                                            .value,
                                    ) * 100,
                                )
                            "
                    /></label>
                </div>
                <h3>Services needed</h3>
                <div class="services">
                    <label
                        v-for="s in [
                            'Hotels',
                            'Airport transfers',
                            'Private transport',
                            'Tour guide',
                            'Domestic flights',
                            'Nile cruise',
                            'Entrance fees',
                            'Meals',
                            'Visa assistance',
                        ]"
                        :key="s"
                        ><input
                            v-model="form.tailor_made.services"
                            type="checkbox"
                            :value="s"
                        />{{ s }}</label
                    >
                </div>
                <label
                    >Program you want — day by day, or the places to
                    visit<textarea
                        v-model="form.tailor_made.program"
                        rows="5"
                        required
                        placeholder="Day 1: Arrive Cairo&#10;Day 2: Pyramids and the Egyptian Museum&#10;Day 3: Fly to Luxor…"
                    />
                </label>
                <h3>Dates &amp; travelers</h3>
                <div class="flow-form">
                    <label
                        >Check-in<input
                            v-model="form.check_in"
                            type="date"
                            :min="minDate"
                            required /></label
                    ><label>Check-out<input :value="checkout" readonly /></label
                    ><label
                        >Adults<input
                            v-model.number="form.adults"
                            type="number"
                            min="1"
                            max="40"
                            required /></label
                    ><label
                        >Children<input
                            v-model.number="form.children"
                            type="number"
                            min="0"
                            max="20"
                            required /></label
                    ><label
                        >Single supplement (persons)<input
                            v-model.number="form.singles"
                            type="number"
                            min="0"
                            :max="form.adults"
                            required /></label
                    ><label
                        >Notes (optional)<input
                            v-model="form.notes"
                            placeholder="e.g. honeymoon, wheelchair access, connecting rooms"
                    /></label>
                </div>
                <BookingTravelers
                    v-model="form.travelers"
                    :adults="form.adults"
                    :children="form.children"
                />
                <p v-for="(e, k) in form.errors" :key="k" class="flow-error">
                    {{ e }}
                </p>
                <div class="flow-info">
                    The price is set by our team after checking availability.
                    You will see it in <b>Your bookings</b>.<button
                        class="flow-button primary"
                        :disabled="form.processing"
                    >
                        Send tailor-made request
                    </button>
                </div>
            </form>
        </section>
    </div>
</template>
<style scoped>
.tm-overlay {
    position: fixed;
    inset: 0;
    z-index: 80;
    background: var(--flow-backdrop);
    display: grid;
    place-items: center;
    padding: 24px;
}
.tm-modal {
    width: min(1100px, 100%);
    max-height: 90vh;
    overflow: auto;
}
h2 {
    justify-content: space-between;
}
h3 {
    font-weight: 600;
    margin: 18px 0 8px;
}
.services {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 16px;
}
.services label {
    display: flex;
    gap: 6px;
    align-items: center;
}
.services input {
    width: auto;
}
.flow-info {
    display: flex;
    align-items: center;
    gap: 16px;
    margin-top: 16px;
    justify-content: space-between;
}
</style>
