<script setup lang="ts">
import { computed, ref } from 'vue';
import FlowIcon from './FlowIcon.vue';
const props = defineProps<{ workflow?: 'b2b' }>();
const open = ref(false);
const tripSteps = [
    [
        'Lead & Assignment',
        'Sales Manager',
        'Assign the lead to its sales owner. The lead enters My Tasks and the response timer starts.',
    ],
    [
        'Trip Program — برنامج الرحلة',
        'Sales Rep',
        'Complete trip requirements, travelers and the program, then submit to the Sales Manager.',
    ],
    [
        'Manager Approval',
        'Sales Manager',
        'Approve the quotation or return it to Sales with a note.',
    ],
    [
        'Client Accepted',
        'Sales Rep',
        'Send the quotation to the client, record acceptance, prepare the payment plan and upload proof.',
    ],
    [
        'Down Payment Confirmed',
        'Accounting',
        'Confirm the first payment to create the Sales Order and invoice automatically.',
    ],
    [
        'Booking & Costs — الحجز والتكلفة',
        'Reservation',
        'Book each service with its vendor, net cost, confirmation number and payment deadline.',
    ],
    [
        'Vendor Payments',
        'Accounting',
        'Review bills, schedule payment batches and record payments to vendors.',
    ],
    [
        'Confirmed Trip',
        'Accounting',
        'After the trip ends and all customer and vendor payments are settled, close the file to list the customer in Customers.',
    ],
];
const b2bSteps = [
    [
        'Request sent',
        'Partner agency',
        'Choose a package and season rate, or send a tailor-made request with the dates and travelers.',
    ],
    [
        'Review & approve',
        'Sales B2B',
        'Review the request, price tailor-made trips, and set the payment deadline before sending it to Reservation.',
    ],
    [
        'Check availability',
        'Reservation',
        'Confirm the hotels and services, and record what was booked. Confirmation releases the letter to the agency and the invoice to Accounting.',
    ],
    [
        'Collect payment',
        'Accounting',
        'Record each amount received and attach the receipts. The agency can see the remaining balance in Your bookings.',
    ],
    [
        'Paid',
        'Accounting',
        'The booking is fully paid once the remaining balance reaches zero.',
    ],
];
const steps = computed(() => (props.workflow === 'b2b' ? b2bSteps : tripSteps));
</script>
<template>
    <div>
        <button class="flow-button" @click="open = true">How it works</button
        ><Teleport to="body"
            ><div
                v-if="open"
                class="guide-overlay"
                @click.self="open = false"
                @keydown.esc="open = false"
            >
                <section
                    class="guide-panel"
                    role="dialog"
                    aria-modal="true"
                    aria-label="How it works"
                    tabindex="-1"
                >
                    <header>
                        <h2>How it works</h2>
                        <button
                            class="flow-button"
                            aria-label="Close"
                            @click="open = false"
                        >
                            ×
                        </button>
                    </header>
                    <ol>
                        <li v-for="(s, i) in steps" :key="s[0]">
                            <span class="step">{{ i + 1 }}</span>
                            <div>
                                <strong>{{ s[0] }}</strong
                                ><small>{{ s[1] }}</small>
                                <p>{{ s[2] }}</p>
                            </div>
                            <FlowIcon
                                v-if="i < steps.length - 1"
                                name="share"
                            />
                        </li>
                    </ol>
                </section></div
        ></Teleport>
    </div>
</template>
<style scoped>
.guide-overlay {
    position: fixed;
    inset: 0;
    background: var(--flow-backdrop);
    z-index: 100;
    display: grid;
    place-items: center;
    padding: 20px;
}
.guide-panel {
    font:
        14px/1.5 Poppins,
        sans-serif;
    background: white;
    color: #1f2433;
    max-width: 800px;
    width: 100%;
    max-height: 85vh;
    overflow: auto;
    border-radius: 14px;
    padding: 24px;
}
.guide-panel header {
    display: flex;
    justify-content: space-between;
}
.guide-panel h2 {
    font-size: 22px;
    font-weight: 700;
}
.guide-panel ol {
    padding: 0;
    list-style: none;
}
.guide-panel li {
    display: flex;
    gap: 16px;
    padding: 18px 0;
    border-bottom: 1px solid #eee;
}
.guide-panel small {
    display: block;
    color: #9f1820;
}
.guide-panel p {
    color: #6b7280;
    margin: 6px 0;
}
.step {
    flex-shrink: 0;
    display: grid;
    place-items: center;
    width: 32px;
    height: 32px;
    background: #fdf2f3;
    color: #9f1820;
    border-radius: 50%;
}
</style>
