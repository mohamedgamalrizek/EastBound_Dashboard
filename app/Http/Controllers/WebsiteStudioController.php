<?php

namespace App\Http\Controllers;

use App\Models\TravelPackage;
use App\Models\WebsiteContent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use JsonException;
use stdClass;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class WebsiteStudioController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('website.view');
        $canEdit = $request->user()->canAny(['website.create', 'website.update']);

        $filters = $request->validate([
            'kind' => ['sometimes', Rule::in(array_keys(WebsiteContent::SECTIONS))],
            'entry' => 'nullable|integer|min:1',
            'search' => 'nullable|string|max:150',
        ]);
        $kind = $filters['kind'] ?? 'globals';
        $query = WebsiteContent::query()->where('kind', $kind);
        $entry = isset($filters['entry'])
            ? (clone $query)->findOrFail($filters['entry'])
            : ($kind === 'globals' ? (clone $query)->first() : null);

        if (! empty($filters['search'])) {
            $query->whereLike('title', '%'.$filters['search'].'%');
        }

        return Inertia::render('WebsiteStudio', [
            'kind' => $kind,
            'search' => $filters['search'] ?? '',
            'sections' => WebsiteContent::SECTIONS,
            'fixedEntries' => WebsiteContent::FIXED_ENTRIES[$kind] ?? null,
            'entries' => $query->orderBy('sort_order')->orderBy('title')->paginate(24, ['id', 'slug', 'scope', 'title', 'published_at', 'destination_slug'])->withQueryString(),
            'entry' => $entry,
            'websiteLogoUrl' => $kind === 'globals' ? $entry?->logoUrl() : null,
            'counts' => WebsiteContent::query()->published()->selectRaw('kind, count(*) as total')->groupBy('kind')->pluck('total', 'kind'),
            'destinations' => in_array($kind, ['city', 'tour'], true) ? WebsiteContent::query()->where('kind', 'destination')->orderBy('title')->get(['title', 'slug']) : [],
            'cities' => $kind === 'tour' ? WebsiteContent::query()->where('kind', 'city')->orderBy('title')->get(['title', 'slug', 'scope']) : [],
            'packages' => $kind === 'tour' && $canEdit
                ? TravelPackage::query()->where('active', true)->orderBy('title')->get(['id', 'title', 'days', 'nights', 'highlights', 'program', 'included'])
                : [],
            'canEdit' => $request->user()->can($entry ? 'website.update' : 'website.create'),
            'canCreate' => $request->user()->can('website.create'),
            'canPublish' => $request->user()->can('website.publish'),
            'apiKeyRequired' => filled(config('services.website.app_key')),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        Gate::authorize($request->filled('id') ? 'website.update' : 'website.create');

        $data = $request->validate([
            'id' => 'nullable|integer|exists:website_contents,id',
            'version' => 'nullable|required_with:id|integer|min:1',
            'kind' => ['required', Rule::in(array_keys(WebsiteContent::SECTIONS))],
            'slug' => 'required|string|max:120|regex:/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/',
            'title' => 'required|string|max:255',
            'summary' => 'nullable|string|max:2500',
            'body' => 'nullable|string|max:100000',
            'image' => 'nullable|url:http,https|max:2048',
            'logo' => 'prohibited_unless:kind,globals|nullable|image|mimes:png,jpg,jpeg,webp|max:2048|dimensions:max_width=4096,max_height=4096',
            'category' => 'nullable|string|max:100',
            'destination_slug' => 'nullable|string|max:120',
            'city_slug' => 'nullable|string|max:120',
            'tour_type' => ['nullable', Rule::in(['package', 'day-tour'])],
            'duration' => 'nullable|integer|between:1,365',
            'travel_package_id' => 'nullable|integer|exists:travel_packages,id',
            'featured' => 'required|boolean',
            'sort_order' => 'required|integer|between:0,65535',
            'published_at' => 'nullable|date_format:Y-m-d\TH:i',
            'payload' => 'required|string|max:100000',
        ]);
        $kind = $data['kind'];
        $fixedEntries = WebsiteContent::FIXED_ENTRIES[$kind] ?? null;
        if ($fixedEntries && ! isset($fixedEntries[$data['slug']])) {
            throw ValidationException::withMessages(['slug' => 'Choose one of the website’s supported page slugs.']);
        }

        $data['payload'] = $this->payload($data['payload'], $kind);
        $data['published_at'] = isset($data['published_at']) ? Carbon::createFromFormat('!Y-m-d\TH:i', $data['published_at'], 'UTC') : null;
        $data['destination_slug'] = in_array($kind, ['city', 'tour'], true) ? ($data['destination_slug'] ?? null) : null;
        $data['city_slug'] = $kind === 'tour' ? ($data['city_slug'] ?? null) : null;
        $data['scope'] = $kind === 'city' ? ($data['destination_slug'] ?? '') : '';
        $data['travel_package_id'] = $kind === 'tour' ? ($data['travel_package_id'] ?? null) : null;
        $data['category'] = in_array($kind, ['post', 'faq'], true) ? ($data['category'] ?? null) : null;

        if ($data['destination_slug'] || $kind === 'city') {
            $destination = WebsiteContent::query()->where('kind', 'destination')->where('slug', $data['destination_slug'])->exists();
            if (! $destination) {
                throw ValidationException::withMessages(['destination_slug' => 'Choose an existing destination.']);
            }
        }
        if ($data['city_slug'] && ! WebsiteContent::query()->where('kind', 'city')->where('scope', $data['destination_slug'])->where('slug', $data['city_slug'])->exists()) {
            throw ValidationException::withMessages(['city_slug' => 'Choose a city in the selected destination.']);
        }
        if ($kind === 'tour' && (! isset($data['tour_type']) || ! isset($data['duration']))) {
            throw ValidationException::withMessages(['tour_type' => 'Choose a tour type and enter a duration.']);
        }
        if ($data['published_at'] && in_array($kind, ['legal', 'post', 'faq', 'testimonial'], true) && blank($data['body'] ?? null)) {
            throw ValidationException::withMessages(['body' => 'Add the content before publishing.']);
        }

        $logo = $data['logo'] ?? null;
        unset($data['logo']);
        $disk = Storage::disk('local');
        $previousLogo = null;
        $newLogo = $logo?->store('website-branding', 'local');
        if ($newLogo === false) {
            throw ValidationException::withMessages(['logo' => 'The logo could not be stored. Try again.']);
        }

        try {
            $entry = DB::transaction(function () use ($data, $newLogo, &$previousLogo): WebsiteContent {
                $entry = isset($data['id']) ? WebsiteContent::query()->lockForUpdate()->findOrFail($data['id']) : new WebsiteContent;
                if ($entry->exists && ($entry->version !== (int) $data['version'] || $entry->kind !== $data['kind'] || $entry->slug !== $data['slug'] || $entry->scope !== $data['scope'])) {
                    throw ValidationException::withMessages(['version' => 'This entry changed or its URL was edited. Reload the editor before saving.']);
                }
                if ($entry->published_at || $data['published_at']) {
                    Gate::authorize('website.publish');
                }
                $data['version'] = $entry->exists ? $entry->version + 1 : 1;
                unset($data['id']);
                if ($newLogo) {
                    $previousLogo = $entry->logo_path;
                    $data['logo_path'] = $newLogo;
                }
                $entry->forceFill($data)->save();

                return $entry;
            });
        } catch (Throwable $exception) {
            if ($newLogo) {
                $disk->delete($newLogo);
            }
            if ($exception instanceof UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['slug' => 'This URL slug is already in use here.']);
            }
            throw $exception;
        }
        if ($previousLogo) {
            $disk->delete($previousLogo);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Website content saved.']);

        return to_route('website-studio.index', ['kind' => $kind, 'entry' => $entry->id]);
    }

    public function publication(Request $request, WebsiteContent $entry): RedirectResponse
    {
        Gate::authorize('website.publish');
        $data = $request->validate(['version' => 'required|integer|min:1', 'published_at' => 'present|nullable|date_format:Y-m-d\TH:i']);
        DB::transaction(function () use ($entry, $data): void {
            $entry = WebsiteContent::lockForUpdate()->findOrFail($entry->id);
            if ((int) $data['version'] !== $entry->version) {
                throw ValidationException::withMessages(['version' => 'This entry changed. Reload before publishing.']);
            }
            if ($data['published_at'] && in_array($entry->kind, ['legal', 'post', 'faq', 'testimonial'], true) && blank($entry->body)) {
                throw ValidationException::withMessages(['body' => 'Add the content before publishing.']);
            }

            $entry->forceFill([
                'published_at' => $data['published_at'] ? Carbon::createFromFormat('!Y-m-d\TH:i', $data['published_at'], 'UTC') : null,
                'version' => $entry->version + 1,
            ])->save();
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Publication status saved.']);

        return back();
    }

    public function logo(Request $request, string $filename): BinaryFileResponse
    {
        $path = 'website-branding/'.$filename;
        $entry = WebsiteContent::query()->where('kind', 'globals')->where('slug', 'globals')->where('logo_path', $path)->firstOrFail();
        $published = $entry->published_at?->lte(now()) ?? false;
        abort_unless($published || $request->user()?->can('website.view'), 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        return response()->file($disk->path($path), [
            'Cache-Control' => $published ? 'public, no-cache' : 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function payload(string $json, string $kind): array
    {
        try {
            $object = json_decode($json, depth: 32, flags: JSON_THROW_ON_ERROR);
            if (! $object instanceof stdClass) {
                throw new JsonException;
            }
        } catch (JsonException) {
            throw ValidationException::withMessages(['payload' => 'Enter a valid JSON object.']);
        }
        $payload = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        $rules = match ($kind) {
            'globals' => [
                'brand' => 'sometimes|array', 'contact' => 'sometimes|array',
                'header' => 'sometimes|array', 'footer' => 'sometimes|array',
                'navigation' => 'sometimes|array|list|max:100',
                'navigation.*' => 'array',
                'navigation.*.url' => ['nullable', 'string', 'max:2048', 'regex:~\A(?:https?://[^\s\x5c]+|/(?![/\x5c])[^\s\x5c]*|#[^\s\x5c]+)\z~i'],
            ],
            'page' => ['sections' => 'sometimes|array|list|max:100', 'sections.*' => 'array'],
            'tour' => ['itinerary' => 'sometimes|array|list|max:365', 'itinerary.*' => 'array'],
            default => [],
        };
        Validator::make($payload, $rules)->validate();

        return $payload;
    }
}
