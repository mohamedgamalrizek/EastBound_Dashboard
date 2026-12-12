<script setup lang="ts">
import { Toaster } from "@/components/ui/sonner";
</script>
<template>
    <Toaster
        position="top-right"
        theme="light"
        close-button
        :duration="5000"
        :visible-toasts="3"
        :expand="false"
        class="flow-notifications"
        :toast-options="{
            classes: {
                toast: 'flow-toast',
                title: 'flow-toast-title',
                description: 'flow-toast-description',
            },
        }"
    />
</template>
<style>
.flow-notifications {
    --width: 380px;
    --border-radius: 14px;
    font-family: Poppins, "Segoe UI", sans-serif;
}
.flow-notifications [data-sonner-toast].flow-toast {
    background: #fff !important;
    color: #1f2433 !important;
    border: 1px solid #e8eaef !important;
    border-left: 4px solid #9f1820 !important;
    border-radius: 14px !important;
    padding: 18px !important;
    gap: 14px !important;
    box-shadow: 0 12px 40px #1f24331c !important;
}
.flow-notifications [data-sonner-toast][data-type="success"].flow-toast {
    border-left-color: #16a34a !important;
}
.flow-notifications [data-type="success"] [data-icon] {
    color: #16a34a;
}
.flow-notifications [data-type="error"].flow-toast {
    border-left-color: #dc2626 !important;
}
.flow-notifications [data-type="error"] [data-icon] {
    color: #dc2626;
}
.flow-notifications [data-type="warning"].flow-toast {
    border-left-color: #d97706 !important;
}
.flow-notifications [data-type="warning"] [data-icon] {
    color: #d97706;
}
.flow-notifications [data-type="info"] [data-icon] {
    color: #2563eb;
}
.flow-notifications .flow-toast-title {
    font-size: 13px;
    font-weight: 700;
}
.flow-notifications .flow-toast-description {
    font-size: 12px;
    line-height: 1.6;
    color: #6b7280 !important;
}
.flow-notifications [data-close-button] {
    background: white !important;
    border-color: #e8eaef !important;
    color: #6b7280 !important;
}
.flow-notifications [data-close-button]:focus-visible {
    outline: 2px solid #9f1820;
    outline-offset: 3px;
}
@media (prefers-reduced-motion: reduce) {
    .flow-notifications * {
        transition: none !important;
        animation: none !important;
    }
}
@media print {
    .flow-notifications {
        display: none !important;
    }
}
</style>
