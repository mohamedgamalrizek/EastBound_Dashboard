<script setup lang="ts">
import { watch } from 'vue';
export type Traveler = {
    type: string;
    age: number | null;
    name: string;
    nationality: string;
    passport: string;
    id_number: string;
    copy: File | null;
};
const props = defineProps<{
    adults: number;
    children: number;
    childMax?: number;
    freeUnder?: number;
}>();
const rows = defineModel<Traveler[]>({ required: true });
watch(
    () => [props.adults, props.children],
    () => {
        const adults = rows.value.filter((t) => t.type === 'Adult'),
            children = rows.value.filter((t) => t.type === 'Child');
        const group = (type: string, n: number, old: Traveler[]) =>
            Array.from(
                { length: Math.min(1000, Math.max(0, n)) },
                (_, i) =>
                    old[i] || {
                        type,
                        age: type === 'Child' ? 0 : null,
                        name: '',
                        nationality: '',
                        passport: '',
                        id_number: '',
                        copy: null,
                    },
            );
        rows.value = [
            ...group('Adult', props.adults, adults),
            ...group('Child', props.children, children),
        ];
    },
    { immediate: true },
);
</script>
<template>
    <div>
        <h3>
            Travelers
            <small
                >— name as in passport, nationality, passport number; ID number
                if they have one</small
            >
        </h3>
        <div class="flow-scroll">
            <table class="flow-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Type</th>
                        <th>Full name</th>
                        <th>Nationality</th>
                        <th>Passport no.</th>
                        <th>ID no. (optional)</th>
                        <th>Passport copy</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(t, i) in rows" :key="i">
                        <td>{{ i + 1 }}</td>
                        <td>
                            <select
                                v-if="t.type === 'Child'"
                                v-model="t.age"
                                aria-label="Child age"
                            >
                                <option
                                    v-for="age in (childMax ?? 17) + 1"
                                    :key="age"
                                    :value="age - 1"
                                >
                                    {{ age - 1 }} yrs{{
                                        freeUnder && age - 1 < freeUnder
                                            ? ' — free'
                                            : ''
                                    }}
                                </option></select
                            ><span v-else>Adult</span>
                        </td>
                        <td>
                            <input
                                v-model="t.name"
                                placeholder="As in passport"
                                required
                                maxlength="255"
                            />
                        </td>
                        <td>
                            <input
                                v-model="t.nationality"
                                placeholder="Nationality"
                                required
                                maxlength="100"
                            />
                        </td>
                        <td>
                            <input
                                v-model="t.passport"
                                placeholder="Passport no."
                                required
                                maxlength="100"
                            />
                        </td>
                        <td>
                            <input
                                v-model="t.id_number"
                                placeholder="ID no."
                                maxlength="100"
                            />
                        </td>
                        <td>
                            <input
                                type="file"
                                accept=".pdf,.png,.jpg,.jpeg"
                                @change="
                                    t.copy =
                                        ($event.target as HTMLInputElement)
                                            .files?.[0] || null
                                "
                            />
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
<style scoped>
h3 {
    margin: 20px 0 8px;
    font-weight: 600;
}
small {
    font-weight: 400;
    color: #6b7280;
}
input {
    min-width: 130px;
}
input[type='file'] {
    max-width: 220px;
}
select {
    min-width: 85px;
}
</style>
