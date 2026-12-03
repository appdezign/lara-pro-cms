<?php

namespace Lara\Front\Http\Controllers\Api\Base;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Lara\Front\Http\Concerns\HasFrontEntity;
use Lara\Front\Http\Concerns\HasModelClass;
use LaravelLocalization;

class BaseApiController extends Controller
{
    use HasFrontEntity;
    use HasModelClass;

    /**
     * @var string
     */
    protected $modelClass;

    /**
     * @var string|null
     */
    protected $routename;

    /**
     * @var object
     */
    protected $entity;

    /**
     * @var string
     */
    protected $language;

    /**
     * @var array
     */
    protected $columns;

    public function __construct()
    {

        // get model class from child controller
        $this->modelClass = $this->determineModelClass();

        $this->language = LaravelLocalization::getCurrentLocale();

        // only when handling a matched HTTP request: there is no route to read
        // in console, queue or test-bootstrap contexts
        if (Route::current() !== null) {

            // get route name
            $this->routename = Route::current()->getName();

            // get entity
            $this->entity = $this->getFrontEntity($this->routename);

        }

        // default fields
        $this->columns = config('lara-front.lara_api_default_columns');

    }

    /**
     * The published objects of the language, in the entity's sort order.
     *
     * Query: limit (default lara-front.lara_api_object_limit), tag (a tag slug of this
     * entity: only the objects with that tag).
     *
     * @return JsonResponse
     */
    public function index(Request $request)
    {
        // a block without a Lara entity class (widgets) has no API
        abort_if($this->entity === null, 404);

        $limit = (int) $request->query('limit', config('lara-front.lara_api_object_limit'));

        $query = $this->modelClass::query()
            ->langIs($this->language)
            ->isPublished();

        if ($this->entity->getResourceSlug() == 'page') {
            $query->where('cgroup', 'page');
        }

        if ($tag = $request->query('tag')) {
            $query->whereHas('terms', fn ($terms) => $terms
                ->where('slug', $tag)
                ->where('resource_slug', $this->entity->getResourceSlug()));
        }

        $objects = $query
            ->orderBy($this->entity->getPrimarySortField(), $this->entity->getPrimarySortOrder())
            ->limit(max($limit, 1))
            ->get($this->getApiColumns());

        return response()->json($objects->map(fn ($object) => $this->toApiArray($object, false, false, false))->values());
    }

    /**
     * One published object, by id or slug (in the language).
     *
     * Query: image=full (1920x1440 instead of 1280x960), media=true (the images with their
     * details and the original file's url), files=true (the attached files).
     *
     * @param  string|int|null  $id
     * @return JsonResponse
     */
    public function show(Request $request, $id = null)
    {
        abort_if($this->entity === null, 404);

        $query = $this->modelClass::query()->isPublished();

        $object = is_numeric($id)
            ? $query->find($id, $this->getApiColumns())
            : $query->langIs($this->language)->where('slug', $id)->first($this->getApiColumns());

        if (! $object) {
            return response()->json(null, 404);
        }

        return response()->json($this->toApiArray(
            $object,
            $request->query('image') === 'full',
            $request->query('media') === 'true',
            $request->query('files') === 'true',
        ));
    }

    /**
     * The default columns plus the entity's standard and custom fields.
     *
     * @return list<string>
     */
    protected function getApiColumns(): array
    {
        $columns = $this->columns;
        $columns[] = 'slug';
        if ($this->entity->hasLead()) {
            $columns[] = 'lead';
        }
        if ($this->entity->hasBody()) {
            $columns[] = 'body';
        }
        foreach ($this->entity->getCustomColumns() as $field) {
            $columns[] = $field->field_name;
        }

        return array_values(array_unique($columns));
    }

    /**
     * The API representation of an object: its columns, its SEO, the featured image and the
     * gallery as image urls, and on request the images in detail and the files.
     *
     * @return array<string, mixed>
     */
    protected function toApiArray(object $object, bool $fullImages, bool $withMedia, bool $withFiles): array
    {
        [$width, $height] = $fullImages ? [1920, 1440] : [1280, 960];

        $data = $object->attributesToArray();

        // Filarank's SEO under the field names of the v8 API: the keywords are the focus
        // keyword and the additional keywords, comma-separated
        $seo = method_exists($object, 'seo') ? $object->seo : null;
        $keywords = array_filter([$seo?->focus_keyword, ...(array) ($seo?->additional_keywords ?? [])], fn ($keyword) => is_string($keyword) && $keyword !== '');
        $data['seo_title'] = $seo?->title;
        $data['seo_description'] = $seo?->description;
        $data['seo_keywords'] = $keywords === [] ? null : implode(', ', $keywords);

        $featured = method_exists($object, 'featured') ? $object->featured() : null;
        $data['image'] = $featured ? glideUrl($featured->path, $width, $height) : null;

        $gallery = method_exists($object, 'gallery') ? $object->gallery()->filter() : collect();
        $data['images'] = $gallery->isNotEmpty()
            ? $gallery->map(fn ($media) => glideUrl($media->path, $width, $height))->values()->all()
            : null;

        if ($withMedia) {
            $data['media'] = method_exists($object, 'images')
                ? $object->images()->with('media')->get()
                    ->filter(fn ($image) => $image->media !== null)
                    ->map(fn ($image) => [
                        'type' => $image->type,
                        'featured' => $image->type === 'featured',
                        'filename' => basename($image->media->path),
                        'mimetype' => $image->media->type,
                        'title' => $image->media->title,
                        'caption' => $image->media->caption,
                        'image_title' => $image->media->title,
                        'image_alt' => $image->media->alt,
                        'image_url' => glideUrl($image->media->path, $width, $height),
                        'original_url' => Storage::disk($image->media->disk)->url($image->media->path),
                    ])->values()->all()
                : [];
        }

        if ($withFiles) {
            $files = collect($object->files?->entity_files ?? [])
                ->filter(fn ($file) => ! empty($file['doc_filename']))
                ->map(fn ($file) => [
                    'filename' => basename($file['doc_filename']),
                    'original' => $file['doc_original'] ?? null,
                    'date' => $file['doc_date'] ?? null,
                    'file_url' => Storage::disk('public')->url($file['doc_filename']),
                ])->values()->all();
            $data['files'] = $files;
            $data['attachments'] = $files === [] ? null : array_column($files, 'file_url');
        }

        return $data;
    }
}
