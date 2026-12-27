<script setup lang="ts">
import { dateAfter } from '@/lib/tripProgram';
export type Rate = {
    season: string;
    from: string;
    to: string;
    adult_cents: number;
    child_cents: number;
    single_cents: number;
    adult_cost_cents: number;
    child_cost_cents: number;
    single_cost_cents: number;
};
export type Supplement = {
    name: string;
    price_cents: number;
    cost_cents: number;
    mandatory: boolean;
};
const rates = defineModel<Rate[]>('rates', { required: true });
const supplements = defineModel<Supplement[]>('supplements', {
    required: true,
});
const fields = [
    ['adult_cents', 'Adult'],
    ['child_cents', 'Child'],
    ['single_cents', 'Single supp.'],
    ['adult_cost_cents', 'Our cost adult'],
    ['child_cost_cents', 'Cost child'],
    ['single_cost_cents', 'Cost single'],
] as const;
function add() {
    const previous = rates.value.at(-1);
    if (previous?.to) {
        rates.value.push({
            ...previous,
            season: 'Low',
            from: dateAfter(previous.to, 1),
            to: dateAfter(previous.to, 91),
        });
        return;
    }
    rates.value.push({
        season: 'Low',
        from: '',
        to: '',
        adult_cents: 0,
        child_cents: 0,
        single_cents: 0,
        adult_cost_cents: 0,
        child_cost_cents: 0,
        single_cost_cents: 0,
    });
}
</script>
<template>
    <div class="season-editor">
        <h3>
            Season rates
            <small
                >— per person. Partners see only the selling columns; the cost
                columns are internal</small
            >
        </h3>
        <div class="flow-scroll">
            <table class="flow-table">
                <thead>
                    <tr>
                        <th>Season</th>
                        <th>From</th>
                        <th>To</th>
                        <th v-for="[key, label] in fields" :key="key">
                            {{ label }}
                        </th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(r, i) in rates" :key="i">
                        <td>
                            <select v-model="r.season">
                                <option
                                    v-for="s in [
                                        'Low',
                                        'Shoulder',
                                        'High',
                                        'Peak',
                                    ]"
                                    :key="s"
                                >
                                    {{ s }}
                                </option>
                            </select>
                        </td>
                        <td><input v-model="r.from" type="date" required /></td>
                        <td>
                            <input
                                v-model="r.to"
                                type="date"
                                :min="r.from"
                                required
                            />
                        </td>
                        <td
                            v-for="[key, label] in fields"
                            :key="key"
                            :class="{ internal: key.includes('cost') }"
                        >
                            <input
                                :aria-label="label"
                                type="number"
                                :min="key === 'adult_cents' ? 0.01 : 0"
                                step="0.01"
                                :value="r[key] / 100"
                                @input="
                                    r[key] = Math.round(
                                        Number(
                                            ($event.target as HTMLInputElement)
                                                .value,
                                        ) * 100,
                                    )
                                "
                                required
                            />
                        </td>
                        <td>
                            <button
                                v-if="rates.length > 1"
                                type="button"
                                class="flow-button"
                                aria-label="Remove season"
                                @click="rates.splice(i, 1)"
                            >
                                ×
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <button type="button" class="flow-button" @click="add">
            + Add season period
        </button>
        <h3>
            Supplements
            <small
                >— extras per person; optional ones the partner can tick,
                mandatory ones are always added</small
            >
        </h3>
        <div class="flow-scroll">
            <table class="flow-table">
                <thead>
                    <tr>
                        <th>Supplement</th>
                        <th>Price / person</th>
                        <th>Our cost / person</th>
                        <th>Mandatory</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(s, i) in supplements" :key="i">
                        <td>
                            <input
                                v-model="s.name"
                                required
                                placeholder="e.g. Petra by Night"
                            />
                        </td>
                        <td>
                            <input
                                type="number"
                                step="0.01"
                                min="0"
                                :value="s.price_cents / 100"
                                @input="
                                    s.price_cents = Math.round(
                                        Number(
                                            ($event.target as HTMLInputElement)
                                                .value,
                                        ) * 100,
                                    )
                                "
                            />
                        </td>
                        <td class="internal">
                            <input
                                type="number"
                                step="0.01"
                                min="0"
                                :value="s.cost_cents / 100"
                                @input="
                                    s.cost_cents = Math.round(
                                        Number(
                                            ($event.target as HTMLInputElement)
                                                .value,
                                        ) * 100,
                                    )
                                "
                            />
                        </td>
                        <td><input v-model="s.mandatory" type="checkbox" /></td>
                        <td>
                            <button
                                type="button"
                                class="flow-button"
                                @click="supplements.splice(i, 1)"
                            >
                                ×
                            </button>
                        </td>
                    </tr>
                    <tr v-if="!supplements.length">
                        <td colspan="5" class="flow-empty">No supplements.</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <button
            type="button"
            class="flow-button"
            @click="
                supplements.push({
                    name: '',
                    price_cents: 0,
                    cost_cents: 0,
                    mandatory: false,
                })
            "
        >
            + Add supplement
        </button>
    </div>
</template>
<style scoped>
.season-editor {
    border-top: 1px solid #eef0f3;
    margin: 18px 0;
    padding-top: 16px;
}
.season-editor h3 {
    font-weight: 600;
    margin: 14px 0;
}
.season-editor small {
    font-weight: 400;
    color: #6b7280;
}
.season-editor input[type='number'] {
    min-width: 90px;
}
.season-editor input[type='date'] {
    min-width: 140px;
}
.internal {
    background: #fffbf5;
}
.season-editor button {
    margin: 8px 0;
}
</style>
