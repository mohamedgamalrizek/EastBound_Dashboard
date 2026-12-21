<script setup lang="ts">
import FlowIcon from '@/components/FlowIcon.vue';
import * as websiteApi from '@/routes/api/v1/website';
import { index, publication, save } from '@/routes/website-studio';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

type EntrySummary = {
    id: number;
    slug: string;
    scope: string;
    title: string;
    destination_slug: string | null;
    published_at: string | null;
};

type Entry = EntrySummary & {
    version: number;
    summary: string | null;
    body: string | null;
    image: string | null;
    city_slug: string | null;
    category: string | null;
    tour_type: string | null;
    duration: number | null;
    travel_package_id: number | null;
    featured: boolean;
    sort_order: number;
    payload: Record<string, unknown>;
};

const props = defineProps<{
    kind: string;
    search: string;
    sections: Record<string, string>;
    fixedEntries: Record<string, string> | null;
    entries: {
        data: EntrySummary[];
        total: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    entry: Entry | null;
    counts: Record<string, number>;
    destinations: { title: string; slug: string }[];
    cities: { title: string; slug: string; scope: string }[];
    packages: {
        id: number;
        title: string;
        days: number;
        nights: number;
        highlights: string | null;
        program: string;
        included: string | null;
    }[];
    canEdit: boolean;
    canCreate: boolean;
    canPublish: boolean;
    apiKeyRequired: boolean;
    websiteLogoUrl: string | null;
}>();

const icons: Record<string, string> = {
    globals: 'settings',
    page: 'file',
    legal: 'lock',
    destination: 'map',
    city: 'target',
    tour: 'brief',
    post: 'file',
    faq: 'inbox',
    testimonial: 'check',
};

const itemNames: Record<string, string> = {
    destination: 'destination',
    city: 'city',
    tour: 'tour',
    post: 'article',
    faq: 'question',
    testimonial: 'testimonial',
};

const fixedRows = computed(() =>
    Object.entries(props.fixedEntries || {}).map(([slug, title]) => ({
        slug,
        title,
        record: props.entries.data.find((entry) => entry.slug === slug),
    })),
);
const studioUrl = (kind: string, entry?: number) =>
    index({ query: { kind, entry } });
const newSlug = ref('');
const search = ref(props.search);
const slugManuallyEdited = ref(false);

function publicationInput(value: string | null) {
    if (!value) return '';
    const date = new Date(value);
    return new Date(date.getTime() - date.getTimezoneOffset() * 60000)
        .toISOString()
        .slice(0, 16);
}

function fields(entry: Entry | null = null, slug = '', title = '') {
    return {
        id: entry?.id ?? null,
        version: entry?.version ?? null,
        kind: props.kind,
        slug: entry?.slug || slug,
        title: entry?.title || title,
        summary: entry?.summary || '',
        body: entry?.body || '',
        image: entry?.image || '',
        logo: null as File | null,
        category: entry?.category || '',
        destination_slug: entry?.destination_slug || '',
        city_slug: entry?.city_slug || '',
        tour_type: entry?.tour_type || (props.kind === 'tour' ? 'package' : ''),
        duration: entry?.duration ?? (props.kind === 'tour' ? 1 : null),
        travel_package_id: entry?.travel_package_id ?? null,
        featured: entry?.featured || false,
        sort_order: entry?.sort_order || 0,
        published_at: publicationInput(entry?.published_at || null),
        payload: JSON.stringify(
            entry?.payload && !Array.isArray(entry.payload)
                ? entry.payload
                : {},
            null,
            2,
        ),
    };
}

const form = useForm(fields(props.entry));
const page = usePage();
const logoPreview = ref('');
const logoInputKey = ref(0);

watch(
    () => form.logo,
    (file, _, onCleanup) => {
        if (!file) {
            logoPreview.value = '';
            return;
        }

        const url = URL.createObjectURL(file);
        logoPreview.value = url;
        onCleanup(() => URL.revokeObjectURL(url));
    },
);

function selectLogo(event: Event) {
    form.logo = (event.target as HTMLInputElement).files?.[0] ?? null;
    form.clearErrors('logo');
}

function resetEditor(entry: Entry | null, slug = '', title = '') {
    form.defaults(fields(entry, slug, title));
    form.resetAndClearErrors();
    logoInputKey.value++;
    slugManuallyEdited.value = Boolean(slug || entry);
}

watch(
    () => [props.kind, props.entry] as const,
    () => {
        newSlug.value =
            props.kind === 'globals' && !props.entry ? 'globals' : '';
        search.value = props.search;
        resetEditor(
            props.entry,
            newSlug.value,
            newSlug.value ? 'Site identity' : '',
        );
    },
    { immediate: true },
);

function openFixed(slug: string, title: string, record?: EntrySummary) {
    if (record) {
        router.visit(studioUrl(props.kind, record.id), {
            preserveScroll: true,
        });
        return;
    }
    if (props.entry) {
        router.visit(studioUrl(props.kind), {
            preserveScroll: true,
            onSuccess: () => {
                newSlug.value = slug;
                resetEditor(null, slug, title);
            },
        });
        return;
    }
    newSlug.value = slug;
    resetEditor(null, slug, title);
}

function titleChanged() {
    if (!form.id && !slugManuallyEdited.value) {
        form.slug = form.title
            .toLowerCase()
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-|-$/g, '');
    }
}

const availableCities = computed(() =>
    props.cities.filter((city) => city.scope === form.destination_slug),
);
const currentStatus = computed(() => status(form.published_at));
const editing = computed(
    () =>
        Boolean(props.entry) ||
        Boolean(newSlug.value) ||
        (!props.fixedEntries && props.canEdit),
);
const apiPath = computed(() => {
    const slug = encodeURIComponent(form.slug);
    const country = encodeURIComponent(form.destination_slug);
    switch (props.kind) {
        case 'page':
            return websiteApi.page.url(slug || 'home');
        case 'legal':
            return websiteApi.legal.url(slug || 'privacy');
        case 'destination':
            return slug
                ? websiteApi.destination.url(slug)
                : websiteApi.destinations.url();
        case 'city':
            return country && slug
                ? websiteApi.city.url({ country, city: slug })
                : websiteApi.destinations.url();
        case 'tour':
            return slug ? websiteApi.tour.url(slug) : websiteApi.tours.url();
        case 'post':
            return slug
                ? websiteApi.article.url(slug)
                : websiteApi.magazine.url();
        case 'faq':
            return websiteApi.faqs.url();
        case 'testimonial':
            return websiteApi.testimonials.url();
        default:
            return websiteApi.globals.url();
    }
});
const status = (value: string | null) =>
    !value
        ? 'Draft'
        : Date.parse(value) > Date.now()
          ? 'Scheduled'
          : 'Published';

const apiResponse = ref('');
const apiStatus = ref('');
const apiKey = ref('');
const apiLoading = ref(false);
const copyLabel = ref('Copy URL');
let previewRequest: AbortController | null = null;

watch(apiPath, () => {
    previewRequest?.abort();
    apiResponse.value = '';
    apiStatus.value = '';
    apiLoading.value = false;
    copyLabel.value = 'Copy URL';
});

async function previewApi() {
    previewRequest?.abort();
    const controller = new AbortController();
    previewRequest = controller;
    apiLoading.value = true;
    apiStatus.value = '';
    apiResponse.value = '';
    try {
        const headers: HeadersInit = { Accept: 'application/json' };
        if (props.apiKeyRequired && apiKey.value)
            headers['X-App-Key'] = apiKey.value;
        const response = await fetch(apiPath.value, {
            headers,
            signal: controller.signal,
        });
        const body = await response.json();
        apiStatus.value = `HTTP ${response.status}`;
        apiResponse.value = JSON.stringify(body, null, 2);
    } catch {
        if (!controller.signal.aborted)
            apiStatus.value = 'Could not read the response';
    } finally {
        if (!controller.signal.aborted) apiLoading.value = false;
    }
}

async function copyUrl() {
    try {
        await navigator.clipboard.writeText(
            new URL(apiPath.value, window.location.origin).href,
        );
        copyLabel.value = 'Copied';
    } catch {
        copyLabel.value = 'Copy unavailable';
    }
}

const publicationForm = useForm({
    version: 0,
    published_at: null as string | null,
});
function setPublication(publish: boolean) {
    if (!props.entry || !props.canPublish) return;
    publicationForm.version = props.entry.version;
    publicationForm.published_at = publish
        ? new Date().toISOString().slice(0, 16)
        : null;
    publicationForm.patch(publication.url(props.entry.id), {
        preserveScroll: true,
    });
}

function saveEntry() {
    form.transform((data) => ({
        ...data,
        published_at: data.published_at
            ? new Date(data.published_at).toISOString().slice(0, 16)
            : null,
    })).post(save.url(), {
        preserveScroll: true,
        onSuccess: () => {
            resetEditor(props.entry);
            apiResponse.value = '';
            apiStatus.value = '';
        },
    });
}

function applyPackage() {
    const source = props.packages.find(
        (item) => item.id === form.travel_package_id,
    );
    if (!source) return;
    form.title = source.title;
    form.summary = source.highlights || '';
    form.body = source.program;
    form.duration = source.days;
    form.tour_type = 'package';
    updatePayload({
        ...payload.value,
        nights: source.nights,
        included: source.included || '',
    });
    titleChanged();
}

const payload = computed<Record<string, unknown>>(() => {
    try {
        const parsed = JSON.parse(form.payload);
        return parsed && typeof parsed === 'object' && !Array.isArray(parsed)
            ? parsed
            : {};
    } catch {
        return {};
    }
});

function updatePayload(value: Record<string, unknown>) {
    form.payload = JSON.stringify(value, null, 2);
}

function objectFields(key: string): Record<string, string> {
    const value = payload.value[key];
    return value && typeof value === 'object' && !Array.isArray(value)
        ? (value as Record<string, string>)
        : {};
}

function updateObject(key: string, field: string, value: string) {
    updatePayload({
        ...payload.value,
        [key]: { ...objectFields(key), [field]: value },
    });
}

const structuredKey = computed(
    () =>
        ({ globals: 'navigation', page: 'sections', tour: 'itinerary' })[
            props.kind
        ] || '',
);
const structuredRows = computed<Record<string, unknown>[]>(() => {
    const value = payload.value[structuredKey.value];
    return Array.isArray(value) ? value : [];
});

const structuredFields = computed(() =>
    props.kind === 'globals'
        ? [
              ['label', 'Label'],
              ['url', 'Link URL'],
          ]
        : props.kind === 'page'
          ? [
                ['type', 'Section type'],
                ['title', 'Heading'],
                ['body', 'Content'],
            ]
          : [
                ['title', 'Day title'],
                ['description', 'What happens'],
            ],
);

function writeRow(rowIndex: number, field: string, value: string) {
    const rows = [...structuredRows.value];
    rows[rowIndex] = { ...rows[rowIndex], [field]: value };
    updatePayload({ ...payload.value, [structuredKey.value]: rows });
}

function moveRow(rowIndex: number, offset: number) {
    const rows = [...structuredRows.value];
    const [row] = rows.splice(rowIndex, 1);
    rows.splice(rowIndex + offset, 0, row);
    updatePayload({ ...payload.value, [structuredKey.value]: rows });
}
</script>

<template>
    <div class="website-studio">
        <Head title="Website Studio" />
        <header class="studio-header">
            <div>
                <div class="studio-breadcrumb">Website / Content</div>
                <h1>Website Studio</h1>
                <p>
                    Manage the content and catalogue published to Eastbound’s
                    website.
                </p>
            </div>
            <a
                href="#website-api-preview"
                class="studio-health"
                aria-label="Go to API preview"
            >
                <span class="health-dot"></span>
                <div>
                    <b>Website API v1</b
                    ><span>{{
                        apiKeyRequired
                            ? 'App key required'
                            : 'Public read access'
                    }}</span>
                </div>
            </a>
        </header>

        <nav class="studio-navigation" aria-label="Website content">
            <Link
                v-for="(label, section) in sections"
                :key="section"
                :href="studioUrl(section)"
                :class="{ 'studio-tab-active': section === kind }"
                :aria-current="section === kind ? 'page' : undefined"
            >
                <FlowIcon :name="icons[section]" :size="16" /> {{ label }}
            </Link>
        </nav>

        <div class="studio-workspace">
            <aside class="studio-panel studio-library">
                <header class="studio-panel-header">
                    <div>
                        <h2>{{ sections[kind] }}</h2>
                        <p>{{ counts[kind] || 0 }} published</p>
                    </div>
                    <Link
                        v-if="!fixedEntries && canCreate && entry"
                        :href="studioUrl(kind)"
                        class="flow-button"
                    >
                        <FlowIcon name="plus" :size="14" /> New
                    </Link>
                </header>
                <form
                    v-if="!fixedEntries"
                    class="studio-search"
                    @submit.prevent="router.get(index.url(), { kind, search })"
                >
                    <input
                        v-model="search"
                        type="search"
                        :placeholder="`Search ${sections[kind].toLowerCase()}`"
                        aria-label="Search content"
                    />
                    <button class="flow-button" type="submit">Search</button>
                </form>
                <div class="studio-library-list">
                    <template v-if="fixedEntries">
                        <button
                            v-for="row in fixedRows"
                            :key="row.slug"
                            type="button"
                            class="studio-entry"
                            :class="{
                                'studio-entry-active':
                                    (row.record?.id === entry?.id &&
                                        Boolean(entry)) ||
                                    newSlug === row.slug,
                            }"
                            @click="openFixed(row.slug, row.title, row.record)"
                        >
                            <span
                                ><b>{{ row.title }}</b
                                ><small>{{ row.slug }}</small></span
                            >
                            <small
                                class="studio-status"
                                :data-status="
                                    status(row.record?.published_at || null)
                                "
                            >
                                {{
                                    row.record
                                        ? status(row.record.published_at)
                                        : 'Not started'
                                }}
                            </small>
                        </button>
                    </template>
                    <template v-else>
                        <Link
                            v-for="row in entries.data"
                            :key="row.id"
                            :href="studioUrl(kind, row.id)"
                            class="studio-entry"
                            :class="{
                                'studio-entry-active': row.id === entry?.id,
                            }"
                            preserve-scroll
                        >
                            <span
                                ><b>{{ row.title }}</b
                                ><small
                                    >{{ row.scope ? `${row.scope}/` : ''
                                    }}{{ row.slug }}</small
                                ></span
                            >
                            <small
                                class="studio-status"
                                :data-status="status(row.published_at)"
                                >{{ status(row.published_at) }}</small
                            >
                        </Link>
                        <p v-if="!entries.data.length" class="studio-empty">
                            {{
                                search
                                    ? 'No entries match your search.'
                                    : 'No entries yet.'
                            }}
                        </p>
                    </template>
                </div>
                <footer
                    v-if="entries.prev_page_url || entries.next_page_url"
                    class="studio-pagination"
                >
                    <Link
                        v-if="entries.prev_page_url"
                        :href="entries.prev_page_url"
                        >Previous</Link
                    >
                    <Link
                        v-if="entries.next_page_url"
                        :href="entries.next_page_url"
                        >Next</Link
                    >
                </footer>
            </aside>

            <section class="studio-panel studio-editor">
                <template v-if="editing">
                    <header class="studio-panel-header">
                        <div>
                            <h2>
                                {{
                                    entry?.title ||
                                    (fixedEntries
                                        ? fixedEntries[newSlug]
                                        : 'New ' + itemNames[kind])
                                }}
                            </h2>
                            <p>
                                {{
                                    entry
                                        ? `/${entry.slug}`
                                        : 'Create website content'
                                }}
                            </p>
                        </div>
                        <span
                            class="studio-status"
                            :data-status="currentStatus"
                            >{{ currentStatus }}</span
                        >
                    </header>

                    <form class="studio-edit-form" @submit.prevent="saveEntry">
                        <fieldset
                            :disabled="
                                !canEdit ||
                                form.processing ||
                                (!!entry?.published_at && !canPublish)
                            "
                        >
                            <div
                                v-if="kind === 'tour' && packages.length"
                                class="studio-import"
                            >
                                <label
                                    >Existing B2B package
                                    <select v-model="form.travel_package_id">
                                        <option :value="null">
                                            Select a package to copy
                                        </option>
                                        <option
                                            v-for="item in packages"
                                            :key="item.id"
                                            :value="item.id"
                                        >
                                            {{ item.title }} ·
                                            {{ item.days }} days
                                        </option>
                                    </select>
                                </label>
                                <button
                                    class="flow-button"
                                    type="button"
                                    :disabled="!form.travel_package_id"
                                    @click="applyPackage"
                                >
                                    Copy public details
                                </button>
                            </div>

                            <div class="studio-fields">
                                <label
                                    >{{
                                        kind === 'faq'
                                            ? 'Question'
                                            : kind === 'testimonial'
                                              ? 'Traveller name'
                                              : 'Title'
                                    }}
                                    <input
                                        v-model="form.title"
                                        required
                                        maxlength="255"
                                        @input="titleChanged"
                                    />
                                </label>
                                <label
                                    >URL slug
                                    <input
                                        v-model="form.slug"
                                        required
                                        maxlength="120"
                                        pattern="[a-z0-9]+(-[a-z0-9]+)*"
                                        :readonly="
                                            Boolean(entry || fixedEntries)
                                        "
                                        @input="slugManuallyEdited = true"
                                    />
                                </label>
                                <label v-if="kind === 'city' || kind === 'tour'"
                                    >Destination
                                    <select
                                        v-model="form.destination_slug"
                                        :required="kind === 'city'"
                                        :disabled="
                                            Boolean(entry) && kind === 'city'
                                        "
                                        @change="form.city_slug = ''"
                                    >
                                        <option value="">
                                            {{
                                                kind === 'city'
                                                    ? 'Choose a destination'
                                                    : 'No destination selected'
                                            }}
                                        </option>
                                        <option
                                            v-for="destination in destinations"
                                            :key="destination.slug"
                                            :value="destination.slug"
                                        >
                                            {{ destination.title }}
                                        </option>
                                    </select>
                                </label>
                                <label v-if="kind === 'tour'"
                                    >City
                                    <select
                                        v-model="form.city_slug"
                                        :disabled="!form.destination_slug"
                                    >
                                        <option value="">All cities</option>
                                        <option
                                            v-for="city in availableCities"
                                            :key="city.slug"
                                            :value="city.slug"
                                        >
                                            {{ city.title }}
                                        </option>
                                    </select>
                                </label>
                                <template v-if="kind === 'tour'">
                                    <label
                                        >Tour type
                                        <select
                                            v-model="form.tour_type"
                                            required
                                        >
                                            <option value="package">
                                                Package
                                            </option>
                                            <option value="day-tour">
                                                Day tour
                                            </option>
                                        </select>
                                    </label>
                                    <label
                                        >Duration in days
                                        <input
                                            v-model="form.duration"
                                            type="number"
                                            required
                                            min="1"
                                            max="365"
                                    /></label>
                                    <label class="studio-checkbox"
                                        ><input
                                            v-model="form.featured"
                                            type="checkbox"
                                        />
                                        Featured tour</label
                                    >
                                </template>
                                <label v-if="kind === 'faq' || kind === 'post'"
                                    >Category
                                    <input
                                        v-model="form.category"
                                        maxlength="100"
                                /></label>
                                <label v-if="!fixedEntries"
                                    >Display order
                                    <input
                                        v-model="form.sort_order"
                                        type="number"
                                        min="0"
                                        max="65535"
                                /></label>
                                <template
                                    v-if="
                                        !['globals', 'faq', 'legal'].includes(
                                            kind,
                                        )
                                    "
                                >
                                    <label class="studio-span"
                                        >Image URL
                                        <input
                                            v-model="form.image"
                                            type="url"
                                            placeholder="https://"
                                    /></label>
                                    <label class="studio-span"
                                        >Summary
                                        <textarea
                                            v-model="form.summary"
                                            rows="2"
                                            maxlength="2500"
                                        />
                                    </label>
                                </template>
                                <label
                                    v-if="kind !== 'globals'"
                                    class="studio-span"
                                >
                                    {{
                                        {
                                            faq: 'Answer',
                                            testimonial: 'Quote',
                                            tour: 'Description',
                                            post: 'Article content (Markdown)',
                                        }[kind] || 'Main content'
                                    }}
                                    <textarea
                                        v-model="form.body"
                                        :rows="
                                            kind === 'post' || kind === 'legal'
                                                ? 10
                                                : 5
                                        "
                                    />
                                </label>
                            </div>

                            <div
                                v-if="kind === 'globals'"
                                class="studio-fields studio-content-block"
                            >
                                <h3 class="studio-span">
                                    Brand and company contact
                                </h3>
                                <label
                                    >Brand name
                                    <input
                                        :value="objectFields('brand').name"
                                        @input="
                                            updateObject(
                                                'brand',
                                                'name',
                                                (
                                                    $event.target as HTMLInputElement
                                                ).value,
                                            )
                                        "
                                        placeholder="From System Settings"
                                /></label>
                                <label
                                    >Tagline
                                    <input
                                        :value="objectFields('brand').tagline"
                                        @input="
                                            updateObject(
                                                'brand',
                                                'tagline',
                                                (
                                                    $event.target as HTMLInputElement
                                                ).value,
                                            )
                                        "
                                        placeholder="From System Settings"
                                /></label>
                                <div class="studio-span studio-logo-upload">
                                    <img
                                        v-if="
                                            logoPreview ||
                                            websiteLogoUrl ||
                                            objectFields('brand').logo ||
                                            page.props.system.logo_url
                                        "
                                        :src="
                                            logoPreview ||
                                            websiteLogoUrl ||
                                            objectFields('brand').logo ||
                                            page.props.system.logo_url ||
                                            undefined
                                        "
                                        alt="Website logo preview"
                                    />
                                    <label>
                                        Website logo
                                        <input
                                            :key="logoInputKey"
                                            type="file"
                                            accept="image/png,image/jpeg,image/webp"
                                            @change="selectLogo"
                                        />
                                        <small
                                            >PNG, JPG or WebP, up to 2
                                            MB.</small
                                        >
                                    </label>
                                </div>
                                <label
                                    >Contact email
                                    <input
                                        type="email"
                                        :value="objectFields('contact').email"
                                        @input="
                                            updateObject(
                                                'contact',
                                                'email',
                                                (
                                                    $event.target as HTMLInputElement
                                                ).value,
                                            )
                                        "
                                        placeholder="From System Settings"
                                /></label>
                                <label
                                    >Contact phone
                                    <input
                                        :value="objectFields('contact').phone"
                                        @input="
                                            updateObject(
                                                'contact',
                                                'phone',
                                                (
                                                    $event.target as HTMLInputElement
                                                ).value,
                                            )
                                        "
                                        placeholder="From System Settings"
                                /></label>
                                <label
                                    >Contact address
                                    <input
                                        :value="objectFields('contact').address"
                                        @input="
                                            updateObject(
                                                'contact',
                                                'address',
                                                (
                                                    $event.target as HTMLInputElement
                                                ).value,
                                            )
                                        "
                                        placeholder="From System Settings"
                                /></label>
                                <label
                                    >Header message
                                    <input
                                        :value="objectFields('header').message"
                                        @input="
                                            updateObject(
                                                'header',
                                                'message',
                                                (
                                                    $event.target as HTMLInputElement
                                                ).value,
                                            )
                                        "
                                /></label>
                                <label
                                    >Footer text
                                    <input
                                        :value="objectFields('footer').text"
                                        @input="
                                            updateObject(
                                                'footer',
                                                'text',
                                                (
                                                    $event.target as HTMLInputElement
                                                ).value,
                                            )
                                        "
                                /></label>
                            </div>

                            <div
                                v-if="structuredKey"
                                class="studio-content-block"
                            >
                                <div class="studio-subheading">
                                    <h3>
                                        {{
                                            {
                                                navigation: 'Navigation links',
                                                sections: 'Page sections',
                                                itinerary: 'Itinerary',
                                            }[structuredKey]
                                        }}
                                    </h3>
                                    <button
                                        type="button"
                                        class="flow-button"
                                        @click="
                                            updatePayload({
                                                ...payload,
                                                [structuredKey]: [
                                                    ...structuredRows,
                                                    {},
                                                ],
                                            })
                                        "
                                    >
                                        <FlowIcon name="plus" :size="14" />
                                        {{
                                            {
                                                navigation: 'Add link',
                                                sections: 'Add section',
                                                itinerary: 'Add day',
                                            }[structuredKey]
                                        }}
                                    </button>
                                </div>
                                <div
                                    v-for="(row, rowIndex) in structuredRows"
                                    :key="rowIndex"
                                    class="studio-block-row"
                                >
                                    <div class="studio-block-actions">
                                        <b
                                            >{{
                                                kind === 'tour'
                                                    ? 'Day '
                                                    : kind === 'page'
                                                      ? 'Section '
                                                      : 'Link '
                                            }}{{ rowIndex + 1 }}</b
                                        >
                                        <button
                                            type="button"
                                            :disabled="rowIndex === 0"
                                            class="flow-button"
                                            aria-label="Move up"
                                            @click="moveRow(rowIndex, -1)"
                                        >
                                            ↑
                                        </button>
                                        <button
                                            type="button"
                                            :disabled="
                                                rowIndex ===
                                                structuredRows.length - 1
                                            "
                                            class="flow-button"
                                            aria-label="Move down"
                                            @click="moveRow(rowIndex, 1)"
                                        >
                                            ↓
                                        </button>
                                        <button
                                            type="button"
                                            class="flow-button"
                                            @click="
                                                updatePayload({
                                                    ...payload,
                                                    [structuredKey]:
                                                        structuredRows.filter(
                                                            (_, i) =>
                                                                i !== rowIndex,
                                                        ),
                                                })
                                            "
                                        >
                                            Remove
                                        </button>
                                    </div>
                                    <label
                                        v-for="[key, label] in structuredFields"
                                        :key="key"
                                        >{{ label }}
                                        <textarea
                                            v-if="
                                                key === 'body' ||
                                                key === 'description'
                                            "
                                            :value="String(row?.[key] ?? '')"
                                            rows="3"
                                            @input="
                                                writeRow(
                                                    rowIndex,
                                                    key,
                                                    (
                                                        $event.target as HTMLTextAreaElement
                                                    ).value,
                                                )
                                            "
                                        />
                                        <input
                                            v-else
                                            :value="String(row?.[key] ?? '')"
                                            @input="
                                                writeRow(
                                                    rowIndex,
                                                    key,
                                                    (
                                                        $event.target as HTMLInputElement
                                                    ).value,
                                                )
                                            "
                                        />
                                    </label>
                                </div>
                            </div>

                            <details
                                class="studio-content-block studio-advanced"
                            >
                                <summary>Advanced API fields</summary>
                                <label
                                    >Content JSON
                                    <textarea
                                        v-model="form.payload"
                                        rows="8"
                                        spellcheck="false"
                                    />
                                </label>
                            </details>

                            <div v-if="canPublish" class="studio-publication">
                                <label
                                    >Publication date and time
                                    <input
                                        v-model="form.published_at"
                                        type="datetime-local"
                                    />
                                </label>
                                <button
                                    type="button"
                                    class="flow-button"
                                    @click="
                                        form.published_at = publicationInput(
                                            new Date().toISOString(),
                                        )
                                    "
                                >
                                    Publish now
                                </button>
                                <button
                                    v-if="form.published_at"
                                    type="button"
                                    class="flow-button"
                                    @click="form.published_at = ''"
                                >
                                    Set as draft
                                </button>
                            </div>
                        </fieldset>
                        <ul
                            v-if="Object.keys(form.errors).length"
                            class="studio-errors"
                            role="alert"
                        >
                            <li
                                v-for="(error, field) in form.errors"
                                :key="field"
                            >
                                {{ error }}
                            </li>
                        </ul>
                        <footer
                            v-if="canPublish && !canEdit && entry"
                            class="studio-editor-footer"
                        >
                            <button
                                class="flow-button primary"
                                type="button"
                                :disabled="publicationForm.processing"
                                @click="setPublication(!entry.published_at)"
                            >
                                {{
                                    entry.published_at
                                        ? 'Set as draft'
                                        : 'Publish now'
                                }}
                            </button>
                            <p
                                v-for="(error, field) in publicationForm.errors"
                                :key="field"
                                class="flow-error"
                                role="alert"
                            >
                                {{ error }}
                            </p>
                        </footer>
                        <footer
                            v-if="
                                canEdit && (!entry?.published_at || canPublish)
                            "
                            class="studio-editor-footer"
                        >
                            <span>{{
                                currentStatus === 'Draft'
                                    ? 'Drafts are visible only in Website Studio.'
                                    : currentStatus === 'Scheduled'
                                      ? 'This entry goes live at the scheduled time.'
                                      : 'Saving publishes these changes to the website API.'
                            }}</span>
                            <button
                                class="flow-button primary"
                                :disabled="form.processing"
                            >
                                {{
                                    form.processing
                                        ? 'Saving…'
                                        : currentStatus === 'Draft'
                                          ? 'Save draft'
                                          : 'Save publication'
                                }}
                            </button>
                        </footer>
                    </form>
                </template>
                <div v-else class="studio-empty-editor">
                    <FlowIcon :name="icons[kind]" :size="28" />
                    <h2>{{ sections[kind] }}</h2>
                    <p>
                        Choose an entry to view its content and publication
                        status.
                    </p>
                </div>
            </section>
        </div>

        <section id="website-api-preview" class="studio-panel studio-api">
            <header class="studio-panel-header">
                <div>
                    <h2>API preview</h2>
                    <p>Inspect the live response the website receives.</p>
                </div>
            </header>
            <div class="studio-api-body">
                <div class="studio-endpoint">
                    <b>GET</b><code>{{ apiPath }}</code>
                </div>
                <div class="studio-api-actions">
                    <label v-if="apiKeyRequired"
                        >App key
                        <input
                            v-model="apiKey"
                            type="password"
                            autocomplete="off"
                    /></label>
                    <button class="flow-button" type="button" @click="copyUrl">
                        {{ copyLabel }}
                    </button>
                    <button
                        class="flow-button primary"
                        type="button"
                        :disabled="apiLoading"
                        @click="previewApi"
                    >
                        {{ apiLoading ? 'Loading…' : 'Preview response' }}
                    </button>
                </div>
                <p v-if="apiStatus" class="studio-api-status" role="status">
                    {{ apiStatus }}
                </p>
                <pre v-if="apiResponse" tabindex="0">{{ apiResponse }}</pre>
            </div>
        </section>
    </div>
</template>

<style scoped>
.website-studio {
    --studio-line: #e7e9ef;
    --studio-muted: #657085;
    --studio-ink: #19243a;
    --studio-brand: #9f1820;
    color: var(--studio-ink);
    max-width: var(--flow-content-max-width, 1480px);
    margin-inline: auto;
}
.studio-header {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 18px;
    padding: 8px 0 24px;
}
.studio-breadcrumb {
    font-size: 12px;
    color: var(--studio-muted);
    margin-bottom: 7px;
}
.studio-header h1 {
    font-size: clamp(27px, 4vw, 39px);
    letter-spacing: -0.045em;
    font-weight: 700;
    line-height: 1.15;
}
.studio-header p {
    margin-top: 7px;
    color: var(--studio-muted);
}
.studio-health {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 10px 14px;
    background: #fff;
    border: 1px solid var(--studio-line);
    border-radius: 10px;
}
.studio-health span:not(.health-dot) {
    display: block;
    color: var(--studio-muted);
    font-size: 11px;
}
.health-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #16814a;
    box-shadow: 0 0 0 4px #e9faef;
}
.studio-navigation {
    display: flex;
    gap: 6px;
    overflow-x: auto;
    padding: 5px;
    background: #fff;
    border: 1px solid var(--studio-line);
    border-radius: 12px;
    margin-bottom: 20px;
}
.studio-navigation a {
    display: flex;
    align-items: center;
    gap: 7px;
    padding: 10px 12px;
    border-radius: 8px;
    color: #47546b;
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
}
.studio-navigation a:hover {
    background: #f5f7fa;
}
.studio-navigation .studio-tab-active {
    color: var(--studio-brand);
    background: #fdf0f1;
}
.studio-workspace {
    display: grid;
    grid-template-columns: minmax(240px, 0.65fr) minmax(0, 1.8fr);
    gap: 18px;
    align-items: start;
}
.studio-panel {
    border: 1px solid var(--studio-line);
    background: white;
    border-radius: 13px;
    overflow: hidden;
}
.studio-panel-header {
    padding: 17px 20px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    border-bottom: 1px solid var(--studio-line);
}
.studio-panel-header h2,
.studio-empty-editor h2 {
    font-size: 17px;
    font-weight: 700;
    line-height: 1.3;
}
.studio-panel-header p {
    color: var(--studio-muted);
    font-size: 12px;
    margin-top: 3px;
}
.studio-library-list {
    padding: 7px;
}
.studio-entry {
    display: flex;
    width: 100%;
    align-items: center;
    justify-content: space-between;
    gap: 9px;
    padding: 10px 11px;
    text-align: left;
    border-radius: 8px;
}
.studio-entry:hover {
    background: #f7f8fa;
}
.studio-entry-active,
.studio-entry-active:hover {
    background: #fdf0f1;
    color: var(--studio-brand);
}
.studio-entry b,
.studio-entry span small {
    display: block;
    overflow-wrap: anywhere;
}
.studio-entry b {
    font-size: 13px;
}
.studio-entry span small {
    color: var(--studio-muted);
    font-size: 11px;
}
.studio-status {
    display: inline-flex;
    font-size: 10px;
    padding: 4px 8px;
    border-radius: 100px;
    color: #52617a;
    background: #edf0f5;
    white-space: nowrap;
    font-weight: 700;
}
.studio-status[data-status='Published'] {
    color: #166534;
    background: #e8f8ed;
}
.studio-status[data-status='Scheduled'] {
    color: #874a08;
    background: #fff2d6;
}
.studio-search,
.studio-pagination {
    display: flex;
    gap: 6px;
    padding: 10px 12px;
}
.studio-pagination {
    justify-content: space-between;
    color: var(--studio-brand);
}
.studio-empty {
    padding: 25px 12px;
    color: var(--studio-muted);
    font-size: 13px;
}
.studio-empty-editor {
    min-height: 290px;
    display: grid;
    place-content: center;
    justify-items: center;
    text-align: center;
    gap: 9px;
    padding: 24px;
}
.studio-empty-editor svg {
    color: var(--studio-brand);
}
.studio-empty-editor p {
    color: var(--studio-muted);
    font-size: 13px;
}
.studio-edit-form {
    padding: 20px;
}
.studio-edit-form fieldset {
    border: 0;
    min-width: 0;
    display: grid;
    gap: 18px;
}
.studio-fields {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px;
}
.studio-span {
    grid-column: 1 / -1;
}
.studio-edit-form label,
.studio-api-actions label {
    display: grid;
    gap: 4px;
    font-size: 12px;
    font-weight: 600;
    color: #35415a;
    min-width: 0;
}
.studio-edit-form input,
.studio-edit-form textarea,
.studio-edit-form select,
.studio-search input,
.studio-api-actions input {
    border: 1px solid #dce1eb;
    border-radius: 8px;
    width: 100%;
    color: var(--studio-ink);
    background: white;
    min-height: 37px;
    padding: 8px 10px;
    font-weight: 400;
}
.studio-edit-form input[readonly] {
    background: #f6f7fa;
    color: var(--studio-muted);
}
.studio-edit-form .studio-checkbox {
    display: flex;
    align-items: center;
    gap: 8px;
}
.studio-checkbox input {
    width: auto;
    accent-color: var(--studio-brand);
}
.studio-logo-upload {
    display: flex;
    flex-wrap: wrap;
    gap: 14px;
    align-items: center;
}
.studio-logo-upload img {
    width: 100px;
    height: 70px;
    padding: 8px;
    border: 1px solid var(--studio-line);
    border-radius: 8px;
    background: #fff;
    object-fit: contain;
}
.studio-logo-upload label {
    flex: 1 1 220px;
}
.studio-logo-upload small {
    color: var(--studio-muted);
}
.studio-content-block,
.studio-publication,
.studio-import {
    padding: 14px;
    background: #f8f9fb;
    border: 1px solid var(--studio-line);
    border-radius: 10px;
}
.studio-content-block h3,
.studio-advanced summary {
    font-weight: 700;
}
.studio-subheading,
.studio-block-actions {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 7px;
}
.studio-block-row {
    display: grid;
    gap: 8px;
    padding: 12px;
    margin-top: 10px;
    border: 1px solid var(--studio-line);
    border-radius: 8px;
    background: #fff;
}
.studio-block-actions b {
    flex: 1;
}
.studio-block-actions button {
    min-height: 28px;
    padding: 3px 9px;
}
.studio-advanced summary {
    cursor: pointer;
}
.studio-advanced label {
    margin-top: 10px;
}
.studio-advanced textarea,
.studio-api pre,
.studio-endpoint code {
    font-family: ui-monospace, SFMono-Regular, monospace;
}
.studio-import,
.studio-publication {
    display: flex;
    gap: 9px;
    flex-wrap: wrap;
    align-items: flex-end;
}
.studio-import label {
    flex: 1 1 210px;
}
.studio-editor-footer {
    display: flex;
    gap: 10px;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    border-top: 1px solid var(--studio-line);
    margin-top: 18px;
    padding-top: 14px;
}
.studio-editor-footer span {
    color: var(--studio-muted);
    font-size: 12px;
}
.studio-errors {
    color: #a11d28;
    font-size: 13px;
    padding: 10px 12px;
    margin-top: 12px;
    border-radius: 8px;
    background: #fff1f2;
}
.studio-api {
    margin-top: 18px;
    scroll-margin-top: 80px;
}
.studio-api-body {
    padding: 18px 20px;
}
.studio-endpoint {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 10px 12px;
    border-radius: 8px;
    background: #f4f6fa;
    overflow-wrap: anywhere;
}
.studio-endpoint b {
    color: #166534;
    font-size: 12px;
}
.studio-api-actions {
    display: flex;
    align-items: flex-end;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 12px;
}
.studio-api-status {
    font-weight: 700;
    margin-top: 10px;
}
.studio-api pre {
    max-height: 420px;
    overflow: auto;
    margin-top: 10px;
    padding: 14px;
    background: #19243a;
    color: #eef4ff;
    border-radius: 8px;
    font-size: 12px;
}
@media (max-width: 850px) {
    .studio-workspace {
        grid-template-columns: minmax(0, 1fr);
    }
    .studio-library-list {
        max-height: 270px;
        overflow-y: auto;
    }
}
@media (max-width: 480px) {
    .studio-fields {
        grid-template-columns: minmax(0, 1fr);
    }
    .studio-edit-form {
        padding: 14px;
    }
}
</style>
