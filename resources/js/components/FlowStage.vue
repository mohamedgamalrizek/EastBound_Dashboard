<script setup lang="ts">
defineProps<{ stage: string }>();
const stages: Record<string, { label: string; color: string }> = {
    new: { label: "New", color: "new" },
    quotation: { label: "Program Draft", color: "amber" },
    changes: { label: "Returned to Sales", color: "red" },
    pending_approval: { label: "Pending Approval", color: "blue" },
    approved: { label: "Approved", color: "purple" },
    accepted: { label: "Awaiting Down Payment", color: "amber" },
    sales_order: { label: "Sales Order", color: "green" },
    booked: { label: "Reserved", color: "teal" },
    lost: { label: "Lost", color: "red" },
    completed: { label: "Confirmed Trip", color: "won" },
};
</script>
<template>
    <span class="sales-badge" :class="'stage-' + stages[stage]?.color">{{
        stages[stage]?.label || stage
    }}</span>
</template>
