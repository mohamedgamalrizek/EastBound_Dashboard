<?php

namespace App\Http\Controllers;

use App\Http\Resources\WebsiteContentResource;
use App\Models\SystemSetting;
use App\Models\WebsiteContent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WebsiteApiController extends Controller
{
    public function globals(): JsonResponse
    {
        $settings = SystemSetting::current();
        $company = $settings->resolved();
        $globals = $this->published('globals')->where('slug', 'globals')->first();
        $content = $globals?->payload ?? [];
        $brand = $content['brand'] ?? [];
        $defaultLogo = $settings->logo_path ? route('system-settings.asset', ['asset' => 'logo', 'v' => $settings->version]) : null;

        return $this->success([
            ...$content,
            'brand' => [
                'name' => $company['company_name'],
                'tagline' => $company['tagline'],
                ...$brand,
                'logo' => $globals?->logoUrl() ?? $brand['logo'] ?? $defaultLogo,
            ],
            'contact' => [
                'email' => $company['company_email'],
                'phone' => $company['company_phone'],
                'address' => $company['company_address'],
                'website' => $company['company_website'],
                ...($content['contact'] ?? []),
            ],
            'header' => (object) ($content['header'] ?? []),
            'footer' => (object) ($content['footer'] ?? []),
            'navigation' => $content['navigation'] ?? [],
        ]);
    }

    public function page(Request $request, string $slug): JsonResponse
    {
        if (! isset(WebsiteContent::FIXED_ENTRIES['page'][$slug])) {
            return $this->missing();
        }

        $page = $this->published('page')->where('slug', $slug)->first();

        return $this->success(['page' => $page ? $this->serialize($request, $page) : null]);
    }

    public function legal(Request $request, string $slug): JsonResponse
    {
        $entry = $this->published('legal')->where('slug', $slug)->first();

        return $entry ? $this->success($this->serialize($request, $entry)) : $this->missing();
    }

    public function destinations(Request $request): JsonResponse
    {
        return $this->orderedCollection($request, 'destination', 'destinations');
    }

    public function destination(Request $request, string $country): JsonResponse
    {
        $entry = $this->published('destination')->where('slug', $country)->first();
        if (! $entry) {
            return $this->missing();
        }

        $cities = $this->published('city')->where('scope', $country)->orderBy('sort_order')->orderBy('id')->get();

        return $this->success(['destination' => [
            ...$this->serialize($request, $entry),
            'cities' => WebsiteContentResource::collection($cities)->resolve($request),
        ]]);
    }

    public function city(Request $request, string $country, string $city): JsonResponse
    {
        if (! $this->published('destination')->where('slug', $country)->exists()) {
            return $this->missing();
        }

        $entry = $this->published('city')->where('scope', $country)->where('slug', $city)->first();

        return $entry ? $this->success(['city' => $this->serialize($request, $entry)]) : $this->missing();
    }

    public function tours(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'page' => 'sometimes|required|integer|min:1|max:1000000',
            'per_page' => 'sometimes|required|integer|between:1,50',
            'sort' => ['sometimes', 'required', Rule::in(['latest', 'duration_asc', 'duration_desc'])],
            'destination' => 'nullable|string|max:120',
            'city' => 'nullable|string|max:120',
            'type' => ['nullable', Rule::in(['package', 'day-tour'])],
            'featured' => 'nullable|boolean',
            'search' => 'nullable|string|max:200',
            'duration_min' => 'nullable|integer|min:1',
            'duration_max' => 'nullable|integer|min:1',
        ]);
        if (isset($filters['duration_min'], $filters['duration_max']) && $filters['duration_max'] < $filters['duration_min']) {
            throw ValidationException::withMessages(['duration_max' => 'The maximum duration must be at least the minimum duration.']);
        }

        $query = $this->published('tour');
        foreach (['destination' => 'destination_slug', 'city' => 'city_slug', 'type' => 'tour_type', 'featured' => 'featured'] as $key => $column) {
            if (isset($filters[$key])) {
                $query->where($column, $filters[$key]);
            }
        }
        foreach (['duration_min' => '>=', 'duration_max' => '<='] as $key => $operator) {
            if (isset($filters[$key])) {
                $query->where('duration', $operator, $filters[$key]);
            }
        }
        $sort = $filters['sort'] ?? 'latest';
        if ($sort !== 'latest') {
            $query->orderBy('duration', $sort === 'duration_asc' ? 'asc' : 'desc');
        }

        return $this->paginated($request, $query, 'tours', $filters, 12);
    }

    public function tour(Request $request, string $slug): JsonResponse
    {
        return $this->detail($request, 'tour', 'tour', $slug);
    }

    public function magazine(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'page' => 'sometimes|required|integer|min:1|max:1000000',
            'per_page' => 'sometimes|required|integer|between:1,50',
            'search' => 'nullable|string|max:200',
            'category' => 'nullable|string|max:100',
        ]);
        $query = $this->published('post');
        if (isset($filters['category'])) {
            $query->where('category', $filters['category']);
        }

        return $this->paginated($request, $query, 'posts', $filters, 9);
    }

    public function article(Request $request, string $slug): JsonResponse
    {
        return $this->detail($request, 'post', 'post', $slug);
    }

    public function faqs(Request $request): JsonResponse
    {
        return $this->orderedCollection($request, 'faq', 'faqs');
    }

    public function testimonials(Request $request): JsonResponse
    {
        return $this->orderedCollection($request, 'testimonial', 'testimonials');
    }

    private function detail(Request $request, string $kind, string $key, string $slug): JsonResponse
    {
        $entry = $this->published($kind)->where('slug', $slug)->first();

        return $entry ? $this->success([$key => $this->serialize($request, $entry)]) : $this->missing();
    }

    private function orderedCollection(Request $request, string $kind, string $key): JsonResponse
    {
        $entries = $this->published($kind)->orderBy('sort_order')->orderBy('id')->get();

        return $this->success([$key => WebsiteContentResource::collection($entries)->resolve($request)]);
    }

    /**
     * @param  Builder<WebsiteContent>  $query
     * @param  array{search?: string|null, per_page?: int, page?: int}  $filters
     */
    private function paginated(Request $request, Builder $query, string $key, array $filters, int $defaultSize): JsonResponse
    {
        if (! empty($filters['search'])) {
            $query->whereLike('title', '%'.$filters['search'].'%');
        }
        $page = $query->orderByDesc('published_at')->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? $defaultSize), page: (int) ($filters['page'] ?? 1));

        return $this->success([
            $key => WebsiteContentResource::collection($page->getCollection())->resolve($request),
            'pagination' => [
                'current_page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    /** @return Builder<WebsiteContent> */
    private function published(string $kind): Builder
    {
        return WebsiteContent::query()->where('kind', $kind)->published();
    }

    private function serialize(Request $request, WebsiteContent $entry): array
    {
        return WebsiteContentResource::make($entry)->resolve($request);
    }

    private function success(array $data): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $data]);
    }

    private function missing(): JsonResponse
    {
        return response()->json(['success' => false, 'message' => 'Content not found.'], 404);
    }
}
