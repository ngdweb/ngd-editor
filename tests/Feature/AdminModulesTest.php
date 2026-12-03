<?php

namespace Tests\Feature;

use App\Models\MobileApp;
use App\Models\Setting;
use App\Models\User;
use App\Support\ModuleRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use ZipArchive;

class AdminModulesTest extends TestCase
{
    use RefreshDatabase;

    private string $publicDir;
    private User $admin;
    private MobileApp $mobileApp;
    private MobileApp $otherApp;

    protected function setUp(): void
    {
        parent::setUp();

        // Keep test uploads out of the real public/ folder.
        $this->publicDir = sys_get_temp_dir() . '/ngd-public-' . uniqid();
        File::makeDirectory($this->publicDir . '/upload', 0775, true);
        $this->app->usePublicPath($this->publicDir);

        $this->admin    = User::factory()->create();
        $this->mobileApp = MobileApp::create(['app_name' => 'Demo', 'package_name' => 'com.test.demo', 'status' => true]);
        $this->otherApp = MobileApp::create(['app_name' => 'Other', 'package_name' => 'com.test.other', 'status' => true]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->publicDir);
        parent::tearDown();
    }

    // ── helpers ──────────────────────────────────────────────────────────

    private function zip(array $files, string $name = 'template.zip'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'zip');
        $zip  = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($files as $entry => $content) {
            $zip->addFromString($entry, $content);
        }
        $zip->close();

        return new UploadedFile($path, $name, 'application/zip', null, true);
    }

    /** A valid dynamic-frame zip (contains a JSON layout), named as given. */
    private function dynZip(string $name = 'layout.zip'): UploadedFile
    {
        return $this->zip(['layout.json' => json_encode(['layers' => [['color' => '0xff0000']]])], $name);
    }

    /** Pair-gallery payload: N brand-new frame+thumbnail(+count) rows. */
    private function pairNew(array $frames, array $thumbs, ?array $counts = null): array
    {
        $p = ['slots' => [], 'frame_files' => [], 'thumb_files' => []];
        foreach ($frames as $i => $frame) {
            $p['slots'][$i]       = 'new';
            $p['frame_files'][$i] = $frame;
            $p['thumb_files'][$i] = $thumbs[$i];
            if ($counts !== null) {
                $p['counts'][$i] = $counts[$i];
            }
        }

        return $p;
    }

    private function video(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'vid') . '.mp4';
        copy(base_path('tests/Fixtures/sample.mp4'), $path);

        return new UploadedFile($path, 'sample.mp4', 'video/mp4', null, true);
    }

    private function pngDataUrl(): string
    {
        $im = imagecreatetruecolor(64, 36);
        imagefill($im, 0, 0, imagecolorallocate($im, 200, 50, 90));
        ob_start();
        imagepng($im);

        return 'data:image/png;base64,' . base64_encode(ob_get_clean());
    }

    /** A real .webp upload (all image fields are webp-only). */
    private function webp(string $name = 'img'): UploadedFile
    {
        $im = imagecreatetruecolor(300, 300);
        imagefill($im, 0, 0, imagecolorallocate($im, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
        $path = tempnam(sys_get_temp_dir(), 'webp') . '.webp';
        imagewebp($im, $path);
        imagedestroy($im);

        return new UploadedFile($path, $name . '.webp', 'image/webp', null, true);
    }

    /**
     * Link categories to an app the way the admin does it now: App form → Categories popup →
     * Save. Keeps the app's other modules as they are and sets $module to exactly $ids.
     */
    private function assignCategories(MobileApp $app, string $module, array $ids)
    {
        $categories = [];
        foreach (ModuleRegistry::keys() as $key) {
            $categories[$key] = $app->categoriesOf($key)->get()->modelKeys();
        }
        $categories[$module] = $ids;
        $app->refresh();

        return $this->put("/apps/{$app->id}", [
            'app_name' => $app->app_name, 'package_name' => $app->package_name, 'platform' => $app->platform,
            'status' => $app->status ? 1 : 0, 'categories_submitted' => 1, 'categories' => $categories,
        ]);
    }

    /**
     * Older tests create a category "for apps" in one go. The category form no longer picks
     * apps, so post it without them, then link the apps directly (App-form linking itself is
     * covered by assignCategories() / the App tests).
     */
    private function postCategory(string $url, array $data)
    {
        $appIds = $data['app_ids'] ?? [];
        unset($data['app_ids']);
        $model  = ModuleRegistry::get(explode('/', trim($url, '/'))[0])['category_model'];
        $lastId = (int) $model::max('id');

        $response = $this->post($url, $data);
        if ($appIds && ($category = $model::where('id', '>', $lastId)->latest('id')->first())) {
            $category->apps()->syncWithoutDetaching($appIds);
        }

        return $response;
    }

    /** A stand-in font file (only the extension is checked, like the real upload rule). */
    private function font(string $name = 'Pacifico.ttf'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'font');
        file_put_contents($path, "\x00\x01\x00\x00" . str_repeat("\x00", 64)); // TrueType magic + padding

        return new UploadedFile($path, $name, 'font/ttf', null, true);
    }

    /** A CSV upload built from rows (first row = header). */
    private function csv(array $rows, string $name = 'filters.csv', bool $bom = false): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'csv');
        $fh   = fopen($path, 'w');
        if ($bom) {
            fwrite($fh, "\xEF\xBB\xBF");
        }
        foreach ($rows as $row) {
            fputcsv($fh, $row);
        }
        fclose($fh);

        return new UploadedFile($path, $name, 'text/csv', null, true);
    }

    /** Payload that creates one valid item for the module. */
    private function itemPayload(string $module): array
    {
        $img = fn ($n = 'img') => $this->webp(is_string($n) ? $n : 'img');

        return match ($module) {
            'frame'          => ['slots' => ['new', 'new'], 'frame_files' => [$img('f1'), $img('f2')], 'thumb_files' => [$img('t1'), $img('t2')]], // two new pairs
            'template'       => ['slots' => ['new', 'new'], 'frame_files' => [$img('f1'), $img('f2')], 'thumb_files' => [$img('t1'), $img('t2')], 'counts' => [2, 3]], // pairs + count
            'dynamic-frame'  => [
                'aspect_ratio' => '4:5', 'is_paid' => 1, 'thumbnail' => $img(),
                'zip' => $this->zip(['layout.json' => json_encode(['path' => ' x ', 'layers' => [['color' => '0xff0000']]]), 'bg.png' => 'x']),
            ],
            'baby-backdrop'  => ['new_images' => [$img('1.png'), $img('2.png')]],
            'video-template' => [
                'title' => 'Happy Birthday', 'thumbnail' => $img(),
                'zip' => $this->zip([
                    'res/data.json' => '{"v":"5.7.4","fr":30,"ip":0,"op":60,"w":100,"h":100,"layers":[]}',
                    'res/images/img_0.png' => 'png',
                    'template.json' => json_encode(['elements' => [['size' => [1080, 1920], 'editable' => 1], ['size' => [500, 500], 'editable' => 0]]]),
                    'evil.php' => '<?php echo 1;',
                ]),
            ],
            'ai-image'       => ['image' => $img(), 'prompt' => 'A watercolor portrait'],
            'ai-video'       => ['video' => $this->video(), 'prompt' => 'Make it dance', 'thumbnail_data' => $this->pngDataUrl()],
            'sticker'        => ['new_images' => [$img('s1'), $img('s2')]],
            'filter'         => ['name' => 'Oil Canvas', 'is_paid' => 1, 'saturation' => 1.27, 'brightness' => -15, 'contrast' => 1.53, 'red' => 1.29, 'green' => 1.1, 'blue' => 1.3],
        };
    }

    public static function modules(): array
    {
        // Modules with categories; flat ones (Font, Doodle) have their own end-to-end test.
        $keys = ModuleRegistry::categoryKeys();

        return array_map(fn ($k) => [$k], array_combine($keys, $keys));
    }

    public static function flatModules(): array
    {
        $keys = array_values(array_diff(ModuleRegistry::keys(), ModuleRegistry::categoryKeys()));

        return array_map(fn ($k) => [$k], array_combine($keys, $keys));
    }

    /** Payload that creates one valid item of a flat module, and a field change for an update. */
    private function flatPayload(string $module): array
    {
        return match ($module) {
            'font'   => [['name' => 'Pacifico', 'is_paid' => 1, 'file' => $this->font(), 'preview' => $this->webp('pv')], ['name' => 'Pacifico Bold']],
            'doodle' => [['name' => 'Heart', 'doodle_type' => 'line', 'is_paid' => 1, 'image' => $this->webp('heart')], ['name' => 'Big Heart', 'doodle_type' => 'image']],
        };
    }

    private function bearer(): array
    {
        return ['Authorization' => 'Bearer ' . Setting::apiToken(), 'Accept' => 'application/json'];
    }

    // ── tests ────────────────────────────────────────────────────────────

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/frame/frames')->assertRedirect('/login');
    }

    public function test_app_crud_and_validation(): void
    {
        $this->actingAs($this->admin);

        // Bad package format and invalid platform are rejected inline.
        $this->post('/apps', ['app_name' => 'X', 'package_name' => 'not a package', 'platform' => 'android'])->assertSessionHasErrors('package_name');
        $this->post('/apps', ['app_name' => 'X', 'package_name' => 'com.test.new', 'platform' => 'windows'])->assertSessionHasErrors('platform');

        // Same package + same platform as an existing app → warned (SweetAlert), not added.
        $before = MobileApp::count();
        $this->post('/apps', ['app_name' => 'Dup', 'package_name' => 'com.test.demo', 'platform' => 'android'])
            ->assertRedirect()
            ->assertSessionHas('app_exists')
            ->assertSessionMissing('success');
        $this->assertSame($before, MobileApp::count());

        // Same package but a DIFFERENT platform → allowed.
        $this->post('/apps', ['app_name' => 'Demo iOS', 'package_name' => 'com.test.demo', 'platform' => 'ios', 'status' => 1])->assertRedirect('/apps');
        $this->assertDatabaseHas('apps', ['package_name' => 'com.test.demo', 'platform' => 'ios']);

        $this->post('/apps', ['app_name' => 'New', 'package_name' => 'com.test.new', 'platform' => 'ios', 'status' => 1])->assertRedirect('/apps');
        $app = MobileApp::where('package_name', 'com.test.new')->firstOrFail();
        $this->assertSame('ios', $app->platform);

        $this->get('/apps?search=new')->assertOk()->assertSee('com.test.new');
        $this->put("/apps/{$app->id}", ['app_name' => 'Renamed', 'package_name' => 'com.test.new', 'platform' => 'android', 'status' => 0])->assertRedirect('/apps');
        $this->assertFalse($app->fresh()->status);
        $this->assertSame('android', $app->fresh()->platform);

        $this->delete("/apps/{$app->id}")->assertSessionHas('success');
        $this->assertNull($app->fresh());
    }

    public function test_api_resolves_app_by_package_and_platform(): void
    {
        $this->actingAs($this->admin);

        // Same package name registered separately for Android and iOS.
        $android = MobileApp::create(['app_name' => 'Dual Android', 'package_name' => 'com.dual.app', 'platform' => 'android', 'status' => true]);
        $ios     = MobileApp::create(['app_name' => 'Dual iOS', 'package_name' => 'com.dual.app', 'platform' => 'ios', 'status' => true]);

        // One category per app (frame module).
        $this->postCategory('/frame/categories', ['app_ids' => [$android->id], 'name' => 'Android Cat', 'status' => 1, 'orientation' => 'portrait', 'image' => $this->webp()])->assertSessionDoesntHaveErrors();
        $this->postCategory('/frame/categories', ['app_ids' => [$ios->id], 'name' => 'iOS Cat', 'status' => 1, 'orientation' => 'portrait', 'image' => $this->webp()])->assertSessionDoesntHaveErrors();

        // platform=android → only the Android app's category.
        $this->postJson('/api/v1/frame/getCategories', ['package_name' => 'com.dual.app', 'platform' => 'android'], $this->bearer())
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Android Cat');

        // platform=ios → only the iOS app's category.
        $this->postJson('/api/v1/frame/getCategories', ['package_name' => 'com.dual.app', 'platform' => 'ios'], $this->bearer())
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'iOS Cat');

        // Platform is REQUIRED on every app lookup — getCategories, and the single call of
        // flat modules (getFonts, getDoodles) — missing / empty / invalid → 422.
        foreach (ModuleRegistry::all() as $module => $cfg) {
            $endpoint = !empty($cfg['flat']) ? $cfg['api_items'] : 'getCategories';
            $this->postJson("/api/v1/{$module}/{$endpoint}", ['package_name' => 'com.dual.app'], $this->bearer())
                ->assertStatus(422)->assertJsonPath('status', false)
                ->assertJsonPath('message', 'The platform field is required. Send "android" or "ios".');
        }
        $this->postJson('/api/v1/frame/getCategories', ['package_name' => 'com.dual.app', 'platform' => ''], $this->bearer())->assertStatus(422);
        $this->postJson('/api/v1/frame/getCategories', ['package_name' => 'com.dual.app', 'platform' => 'windows'], $this->bearer())
            ->assertStatus(422)->assertJsonPath('message', 'The platform must be "android" or "ios".');

        // Any letter case works ("iOS", " IOS ").
        $this->postJson('/api/v1/frame/getCategories', ['package_name' => 'com.dual.app', 'platform' => ' IOS '], $this->bearer())
            ->assertOk()->assertJsonPath('data.0.name', 'iOS Cat');

        // A package registered only for Android is not found when asked for iOS.
        $this->postJson('/api/v1/frame/getCategories', ['package_name' => 'com.test.demo', 'platform' => 'ios'], $this->bearer())
            ->assertNotFound()->assertJsonPath('message', 'Invalid package name.');
    }

    public function test_deleting_app_cascades_only_its_exclusive_data(): void
    {
        $this->actingAs($this->admin);

        // "Solo" belongs only to the demo app; "Shared" also belongs to the other app.
        $this->postCategory('/ai-image/categories', ['app_ids' => [$this->mobileApp->id], 'name' => 'Solo', 'status' => 1, 'image' => $this->webp('c')]);
        $this->postCategory('/ai-image/categories', ['app_ids' => [$this->mobileApp->id, $this->otherApp->id], 'name' => 'Shared', 'status' => 1, 'image' => $this->webp('c')]);
        $solo   = \App\Models\AiImageCategory::where('name', 'Solo')->firstOrFail();
        $shared = \App\Models\AiImageCategory::where('name', 'Shared')->firstOrFail();

        $this->post('/ai-image/images', ['category_id' => $solo->id, 'status' => 1, 'prompt' => 'x', 'image' => $this->webp('pic')]);
        $item     = \App\Models\AiImage::firstOrFail();
        $itemPath = $item->fileRelPath('image');
        $soloCover = $solo->imageRelPath();
        $this->assertFileExists(public_path($itemPath));

        // Delete the demo app → Solo (exclusive) is removed with its item + files; Shared survives.
        $this->delete('/apps/' . $this->mobileApp->id)->assertSessionHas('success');
        $this->assertNull($this->mobileApp->fresh());
        $this->assertNull($solo->fresh());                         // exclusive category gone
        $this->assertNull($item->fresh());                         // its item gone
        $this->assertFileDoesNotExist(public_path($itemPath));     // its files gone
        $this->assertFileDoesNotExist(public_path($soloCover));
        $this->assertNotNull($shared->fresh());                    // shared category survives
        $this->assertEqualsCanonicalizing([$this->otherApp->id], $shared->fresh()->apps->pluck('id')->all());
    }

    public function test_deleting_category_cascades_its_items(): void
    {
        $this->actingAs($this->admin);
        $this->postCategory('/ai-image/categories', ['app_ids' => [$this->mobileApp->id], 'name' => 'Casc', 'status' => 1, 'image' => $this->webp('c')]);
        $cat = \App\Models\AiImageCategory::firstOrFail();
        foreach (['a', 'b', 'c'] as $n) {
            $this->post('/ai-image/images', ['category_id' => $cat->id, 'status' => 1, 'prompt' => 'p', 'image' => $this->webp($n)]);
        }
        $this->assertSame(3, \App\Models\AiImage::count());
        $paths = \App\Models\AiImage::all()->map->fileRelPath('image')->all();

        // Deleting the category removes all 3 items and every file (no "delete items first" block).
        $this->delete('/ai-image/categories/' . $cat->id)->assertSessionHas('success');
        $this->assertSame(0, \App\Models\AiImage::count());
        $this->assertNull($cat->fresh());
        foreach ($paths as $p) {
            $this->assertFileDoesNotExist(public_path($p));
        }
    }

    #[DataProvider('modules')]
    public function test_module_end_to_end(string $module): void
    {
        $this->actingAs($this->admin);
        $cfg  = ModuleRegistry::get($module);
        $slug = $cfg['item_slug'];

        // Category: name + image only — the category form no longer picks apps.
        $this->post("/{$module}/categories", ['name' => 'Birthday'])->assertSessionHasErrors('image')->assertSessionDoesntHaveErrors('app_ids');
        $this->get("/{$module}/categories/create")->assertOk()->assertDontSee('name="app_ids[]"', false);
        $catData = ['name' => 'Birthday', 'status' => 1, 'image' => $this->webp()];
        if (!empty($cfg['category_orientation'])) {
            $catData['orientation'] = 'landscape';
        }
        if (!empty($cfg['category_paid'])) {
            $catData['is_paid'] = 1;
        }
        $this->post("/{$module}/categories", $catData)->assertRedirect("/{$module}/categories");
        $category = $cfg['category_model']::firstOrFail();
        $this->assertFileExists(public_path($category->imageRelPath()));
        $this->assertCount(0, $category->apps); // starts unassigned

        // Apps select it from the App form (module → categories popup); one category can serve many apps.
        $this->assignCategories($this->mobileApp, $module, [$category->id])->assertSessionDoesntHaveErrors();
        $this->assignCategories($this->otherApp, $module, [$category->id])->assertSessionDoesntHaveErrors();
        $this->assertEqualsCanonicalizing([$this->mobileApp->id, $this->otherApp->id], $category->fresh()->apps->pluck('id')->all());

        // A second "Birthday": one app can't hold both, but a third app (no overlap) may take it.
        $this->post("/{$module}/categories", array_merge($catData, ['image' => $this->webp()]))->assertSessionDoesntHaveErrors();
        $otherCategory = $cfg['category_model']::whereKeyNot($category->id)->firstOrFail();
        $this->assignCategories($this->mobileApp, $module, [$category->id, $otherCategory->id])->assertSessionHasErrors("categories.{$module}");
        $this->assertSame([$category->id], $this->mobileApp->categoriesOf($module)->get()->modelKeys()); // unchanged
        $third = MobileApp::create(['app_name' => 'Third', 'package_name' => 'com.test.third', 'status' => true]);
        $this->assignCategories($third, $module, [$otherCategory->id])->assertSessionDoesntHaveErrors();

        // Item: create.
        $this->post("/{$module}/{$slug}", ['category_id' => $category->id, 'status' => 1] + $this->itemPayload($module))
            ->assertSessionDoesntHaveErrors()
            ->assertRedirect("/{$module}/{$slug}");
        $item = $cfg['item_model']::firstOrFail();

        // List page: search + filters + pagination render, and no raw upload paths leak.
        $page = $this->get("/{$module}/{$slug}?search=Birth&app_id={$this->mobileApp->id}&category_id={$category->id}&status=1&per_page=25");
        $page->assertOk()->assertSee('Birthday');
        $this->assertStringNotContainsString('upload/', $page->getContent());
        $catPage = $this->get("/{$module}/categories?search=Birth&app_id={$this->mobileApp->id}")->assertOk()->assertSee('Birthday');
        $this->assertStringNotContainsString('upload/', $catPage->getContent());
        $edit = $this->get("/{$module}/{$slug}/{$item->id}/edit")->assertOk();
        $this->assertStringNotContainsString('upload/', $edit->getContent());
        $this->get("/{$module}/{$slug}?search=zzz-nothing")->assertOk()->assertDontSee('id-badge">' . $item->id . '<', false);

        // API: categories only for the package's app.
        $res = $this->postJson("/api/v1/{$module}/getCategories", ['package_name' => 'com.test.demo', 'platform' => 'android'], $this->bearer())->assertOk();
        // items_count = what getXByCategory returns: images for gallery modules (2 uploaded), records otherwise.
        $res->assertJsonPath('status', true)->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $category->id)
            ->assertJsonPath('data.0.items_count', !empty($cfg['gallery']) ? 2 : 1);
        $this->assertStringContainsString('/upload/', $res->json('data.0.image_url'));
        // getCategories also previews the category's items (≤ 5).
        $this->assertNotEmpty($res->json('data.0.items'));
        $this->assertLessThanOrEqual(5, count($res->json('data.0.items')));

        // API: items are addressed by category id alone (no package name needed).
        $items = $this->postJson("/api/v1/{$module}/{$cfg['api_items']}", ['category_id' => $category->id], $this->bearer())->assertOk();
        $items->assertJsonPath('status', true);
        // Any active category is reachable by its id (items endpoint is not app-scoped).
        $this->postJson("/api/v1/{$module}/{$cfg['api_items']}", ['category_id' => $otherCategory->id], $this->bearer())->assertOk();
        // Unknown id → 404; missing id → 422; no token → 401.
        $this->postJson("/api/v1/{$module}/{$cfg['api_items']}", ['category_id' => 999999], $this->bearer())->assertNotFound();
        $this->postJson("/api/v1/{$module}/{$cfg['api_items']}", [], $this->bearer())->assertStatus(422);
        $this->postJson("/api/v1/{$module}/getCategories", ['package_name' => 'com.test.demo', 'platform' => 'android'])->assertUnauthorized();

        $this->assertModuleSpecifics($module, $item->fresh(), $items->json());

        // Toggle status off → hidden from the API.
        $this->post("/{$module}/{$slug}/{$item->id}/toggle")->assertJson(['value' => false]);
        $this->postJson("/api/v1/{$module}/{$cfg['api_items']}", ['package_name' => 'com.test.demo', 'category_id' => $category->id], $this->bearer())
            ->assertJsonPath('total', 0);

        // Update without new files keeps them.
        $update = ['category_id' => $category->id, 'status' => 1, '_method' => 'PUT'] + match ($module) {
            'dynamic-frame'  => ['aspect_ratio' => '1:1'],
            'video-template' => ['title' => 'Renamed'],
            'ai-image', 'ai-video' => ['prompt' => 'Updated prompt'],
            'frame', 'template' => ['slots' => [0 => '1']],  // keep only the 2nd saved entry
            'baby-backdrop', 'sticker' => ['existing' => [1]], // keep only the 2nd saved image
            'filter'         => ['name' => 'Oil Canvas 2', 'saturation' => 1, 'brightness' => 0, 'contrast' => 1, 'red' => 1, 'green' => 1, 'blue' => 1],
            default          => [],
        };
        $before          = $item->images ?? null;
        $beforeImageRels = !empty($cfg['gallery']) ? $item->imageRelPaths() : [];
        $this->post("/{$module}/{$slug}/{$item->id}", $update)->assertSessionDoesntHaveErrors()->assertRedirect();
        $item->refresh();
        if (!empty($cfg['gallery'])) {
            $this->assertSame([$before[1]], $item->images);        // only the kept name remains
            $this->assertFileDoesNotExist(public_path($beforeImageRels[0])); // removed file gone
        }
        $this->assertTrue($item->status);
        // Files still exist (paths rebuilt from the stored names).
        $keepRels = !empty($cfg['gallery']) ? $item->imageRelPaths() : $item->allFileRelPaths();
        foreach ($keepRels as $rel) {
            $this->assertFileExists(public_path($rel));
        }

        // Deleting the category CASCADES: it removes the item, every file and the cover.
        $fileRels = !empty($cfg['gallery']) ? $item->imageRelPaths() : $item->allFileRelPaths();
        $catImage = $category->imageRelPath();
        $this->delete("/{$module}/categories/{$category->id}")->assertSessionHas('success');
        $this->assertNull($item->fresh());
        $this->assertNull($category->fresh());
        foreach ($fileRels as $rel) {
            $this->assertFileDoesNotExist(public_path($rel));
        }
        $this->assertFileDoesNotExist(public_path($catImage));
    }

    private function assertModuleSpecifics(string $module, $item, array $api): void
    {
        switch ($module) {
            case 'dynamic-frame':
                $this->assertSame('#FF0000', strtoupper(json_decode($item->json, true)['layers'][0]['color']));
                $this->assertSame('x', $api['data'][0]['json']['path']);
                $this->assertTrue($api['data'][0]['is_paid']);
                break;
            case 'template':
                $this->assertCount(2, $item->images);                      // two template entries
                $this->assertCount(2, $api['data']);
                $this->assertArrayHasKey('frame_url', $api['data'][0]);
                $this->assertArrayHasKey('thumbnail_url', $api['data'][0]);
                $this->assertSame(2, $api['data'][0]['count']);            // first entry's count
                break;
            case 'frame':
                $this->assertCount(2, $item->images);                      // two frame pairs in one record
                $this->assertCount(2, $api['data']);                       // API returns the flat pair list
                $this->assertArrayHasKey('frame_url', $api['data'][0]);    // each frame has BOTH urls
                $this->assertArrayHasKey('thumbnail_url', $api['data'][0]);
                break;
            case 'baby-backdrop':
                $this->assertCount(2, $item->images);
                $this->assertCount(2, $api['data']);
                $this->assertSame('landscape', $api['category']['orientation']);
                break;
            case 'video-template':
                $this->assertSame('res/data.html', $item->video_html_path);
                $this->assertFileExists(public_path($item->extract_dir . '/res/data.html'));
                $this->assertFileDoesNotExist(public_path($item->extract_dir . '/evil.php'));
                $this->assertSame('1080', $item->width);
                $this->assertSame(1, $item->total_editable);
                $this->assertStringEndsWith('/res/data.html', $api['data'][0]['video_url']);
                // Admin preview goes through the proxy; traversal outside the folder is refused.
                $this->get("/video-template/templates/{$item->id}/player/res/data.html")->assertOk()->assertHeader('Content-Type', 'text/html; charset=utf-8');
                $this->get("/video-template/templates/{$item->id}/player/res/data.json")->assertOk();
                $this->get("/video-template/templates/{$item->id}/player/../../../../.env")->assertNotFound();
                break;
            case 'ai-video':
                $this->assertNotNull($item->thumbnail);
                $this->assertFileExists(public_path($item->fileRelPath('thumbnail')));
                $this->assertNotNull($api['data'][0]['thumbnail_url']);
                break;
            case 'ai-image':
                $this->assertSame('A watercolor portrait', $api['data'][0]['prompt']);
                break;
            case 'sticker':
                $this->assertCount(2, $item->images);                  // one pack, two stickers
                $this->assertCount(2, $api['data']);                   // flat list of image URLs
                $this->assertIsString($api['data'][0]);
                $this->assertTrue($api['category']['is_paid']);        // pack-level Paid flag
                break;
            case 'filter':
                $f = $api['data'][0];
                $this->assertSame('Oil Canvas', $f['name']);
                $this->assertTrue($f['is_paid']);
                $this->assertEqualsWithDelta(1.27, $f['saturation'], 1e-9);
                $this->assertEqualsWithDelta(-15.0, $f['brightness'], 1e-9);
                $this->assertEqualsWithDelta(1.53, $f['contrast'], 1e-9);
                $this->assertEqualsWithDelta(1.29, $f['red'], 1e-9);
                $this->assertEqualsWithDelta(1.1, $f['green'], 1e-9);
                $this->assertEqualsWithDelta(1.3, $f['blue'], 1e-9);
                break;
        }
    }

    public function test_video_template_zip_without_player_is_rejected(): void
    {
        $this->actingAs($this->admin);
        $cat = \App\Models\VideoTemplateCategory::create(['name' => 'X', 'image' => 'upload/x.webp', 'status' => true]);
        $cat->apps()->attach($this->mobileApp->id);

        $this->post('/video-template/templates', [
            'category_id' => $cat->id, 'title' => 'T', 'thumbnail' => $this->webp(),
            'zip' => $this->zip(['readme.txt' => 'hi']),
        ])->assertSessionHasErrors('zip');
    }

    public function test_category_can_belong_to_multiple_apps(): void
    {
        $this->actingAs($this->admin);

        // A category is created without apps (it is "Unassigned" and hidden from every API)…
        $this->postCategory('/frame/categories', ['name' => 'Shared', 'status' => 1, 'image' => $this->webp()])->assertSessionDoesntHaveErrors();
        $cat = \App\Models\FrameCategory::firstOrFail();
        $this->assertCount(0, $cat->apps);
        $this->get('/frame/categories')->assertSee('Unassigned');
        $this->postJson('/api/v1/frame/getCategories', ['package_name' => 'com.test.demo', 'platform' => 'android'], $this->bearer())->assertJsonCount(0, 'data');

        // …then BOTH apps select it from their App form.
        $this->assignCategories($this->mobileApp, 'frame', [$cat->id])->assertSessionDoesntHaveErrors();
        $this->assignCategories($this->otherApp, 'frame', [$cat->id])->assertSessionDoesntHaveErrors();
        $this->assertEqualsCanonicalizing([$this->mobileApp->id, $this->otherApp->id], $cat->fresh()->apps->pluck('id')->all());
        $this->get("/frame/categories/{$cat->id}/edit")->assertSee('Served to 2 apps')->assertSee('Demo')->assertSee('Other');

        // Both apps see it through the API.
        foreach (['com.test.demo', 'com.test.other'] as $pkg) {
            $this->postJson('/api/v1/frame/getCategories', ['package_name' => $pkg, 'platform' => 'android'], $this->bearer())
                ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Shared');
        }

        // One app deselects it → only that app stops seeing it.
        $this->assignCategories($this->otherApp, 'frame', [])->assertSessionDoesntHaveErrors();
        $this->assertEqualsCanonicalizing([$this->mobileApp->id], $cat->fresh()->apps->pluck('id')->all());
        $this->postJson('/api/v1/frame/getCategories', ['package_name' => 'com.test.other', 'platform' => 'android'], $this->bearer())->assertJsonCount(0, 'data');
        $this->postJson('/api/v1/frame/getCategories', ['package_name' => 'com.test.demo', 'platform' => 'android'], $this->bearer())->assertJsonCount(1, 'data');
    }

    public function test_db_stores_only_the_filename_path_is_rebuilt(): void
    {
        $this->actingAs($this->admin);

        // Category: DB keeps only "logo.webp"; the rebuilt path points under the category folder.
        $this->postCategory('/dynamic-frame/categories', [
            'app_ids' => [$this->mobileApp->id], 'name' => 'My Frames', 'status' => 1, 'image' => $this->webp('logo'),
        ])->assertSessionDoesntHaveErrors();
        $cat = \App\Models\DynamicFrameCategory::firstOrFail();
        $this->assertSame('logo.webp', $cat->image); // name only, not a path
        $this->assertSame('upload/dynamic-frame/My Frames/logo.webp', $cat->imageRelPath());
        $this->assertFileExists(public_path($cat->imageRelPath()));

        // Item files: DB holds the name, rebuilt path is upload/{module}/{Category}/{field}/{name}.
        $this->post('/dynamic-frame/frames', [
            'category_id' => $cat->id, 'status' => 1, 'aspect_ratio' => '4:5', 'zip' => $this->dynZip('rose.zip'), 'thumbnail' => $this->webp('rose-thumb'),
        ])->assertSessionDoesntHaveErrors();
        $dyn = \App\Models\DynamicFrame::firstOrFail();
        $this->assertSame('rose.zip', $dyn->zip);
        $this->assertSame('rose-thumb.webp', $dyn->thumbnail);
        $this->assertSame('upload/dynamic-frame/My Frames/zip/rose.zip', $dyn->fileRelPath('zip'));
        $this->assertSame('upload/dynamic-frame/My Frames/thumbnail/rose-thumb.webp', $dyn->fileRelPath('thumbnail'));
        $this->assertFileExists(public_path($dyn->fileRelPath('zip')));
        $this->assertFileExists(public_path($dyn->fileRelPath('thumbnail')));

        // Same name in the same category → a timestamp is appended; the first file survives.
        $this->post('/dynamic-frame/frames', [
            'category_id' => $cat->id, 'status' => 1, 'aspect_ratio' => '4:5', 'zip' => $this->dynZip('rose.zip'), 'thumbnail' => $this->webp('rose'),
        ])->assertSessionDoesntHaveErrors();
        $second = \App\Models\DynamicFrame::latest('id')->firstOrFail();
        $this->assertNotSame('rose.zip', $second->zip);
        $this->assertStringStartsWith('rose_', $second->zip);
        $this->assertFileExists(public_path($dyn->fileRelPath('zip')));
        $this->assertFileExists(public_path($second->fileRelPath('zip')));

        // AI-image is stored directly in the category folder (no field sub-folder).
        $this->postCategory('/ai-image/categories', ['app_ids' => [$this->mobileApp->id], 'name' => 'Portraits', 'status' => 1, 'image' => $this->webp('c')]);
        $aiCat = \App\Models\AiImageCategory::firstOrFail();
        $this->post('/ai-image/images', ['category_id' => $aiCat->id, 'status' => 1, 'prompt' => 'x', 'image' => $this->webp('sunset')]);
        $ai = \App\Models\AiImage::firstOrFail();
        $this->assertSame('sunset.webp', $ai->image);
        $this->assertSame('upload/ai-image/Portraits/sunset.webp', $ai->fileRelPath('image'));
    }

    public function test_edit_replaces_old_file_and_delete_removes_it(): void
    {
        $this->actingAs($this->admin);
        $this->postCategory('/dynamic-frame/categories', ['app_ids' => [$this->mobileApp->id], 'name' => 'Edit Cat', 'status' => 1, 'image' => $this->webp('cover')]);
        $cat = \App\Models\DynamicFrameCategory::firstOrFail();

        $this->post('/dynamic-frame/frames', ['category_id' => $cat->id, 'status' => 1, 'aspect_ratio' => '1:1', 'zip' => $this->dynZip('old.zip'), 'thumbnail' => $this->webp('oldthumb')]);
        $dyn     = \App\Models\DynamicFrame::firstOrFail();
        $oldPath = $dyn->fileRelPath('zip');
        $this->assertFileExists(public_path($oldPath));

        // Edit with a new zip: old file deleted, new file present, thumbnail untouched.
        $this->put("/dynamic-frame/frames/{$dyn->id}", ['category_id' => $cat->id, 'status' => 1, 'aspect_ratio' => '1:1', 'zip' => $this->dynZip('new.zip')])
            ->assertSessionDoesntHaveErrors();
        $dyn->refresh();
        $this->assertSame('new.zip', $dyn->zip);
        $this->assertFileDoesNotExist(public_path($oldPath));
        $this->assertFileExists(public_path($dyn->fileRelPath('zip')));
        $this->assertFileExists(public_path($dyn->fileRelPath('thumbnail')));

        // Delete removes all of the item's files.
        $paths = $dyn->allFileRelPaths();
        $this->delete("/dynamic-frame/frames/{$dyn->id}")->assertSessionHas('success');
        foreach ($paths as $p) {
            $this->assertFileDoesNotExist(public_path($p));
        }
    }

    public function test_changing_category_moves_the_files(): void
    {
        $this->actingAs($this->admin);
        foreach (['Cat A', 'Cat B'] as $name) {
            $this->postCategory('/dynamic-frame/categories', ['app_ids' => [$this->mobileApp->id], 'name' => $name, 'status' => 1, 'image' => $this->webp('c')]);
        }
        $a = \App\Models\DynamicFrameCategory::where('name', 'Cat A')->firstOrFail();
        $b = \App\Models\DynamicFrameCategory::where('name', 'Cat B')->firstOrFail();

        $this->post('/dynamic-frame/frames', ['category_id' => $a->id, 'status' => 1, 'aspect_ratio' => '1:1', 'zip' => $this->dynZip('pic.zip'), 'thumbnail' => $this->webp('pic2')]);
        $dyn = \App\Models\DynamicFrame::firstOrFail();
        $this->assertStringContainsString('/Cat A/', $dyn->fileRelPath('zip'));
        $this->assertFileExists(public_path($dyn->fileRelPath('zip')));

        // Move to Cat B without re-uploading: the file physically moves.
        $this->put("/dynamic-frame/frames/{$dyn->id}", ['category_id' => $b->id, 'status' => 1, 'aspect_ratio' => '1:1'])->assertSessionDoesntHaveErrors();
        $dyn->refresh();
        $this->assertSame($b->id, $dyn->category_id);
        $this->assertStringContainsString('/Cat B/', $dyn->fileRelPath('zip'));
        $this->assertFileExists(public_path($dyn->fileRelPath('zip')));
        $this->assertFileDoesNotExist(public_path('upload/dynamic-frame/Cat A/zip/pic.zip'));
    }

    public function test_renaming_category_moves_its_folder(): void
    {
        $this->actingAs($this->admin);
        $this->postCategory('/dynamic-frame/categories', ['app_ids' => [$this->mobileApp->id], 'name' => 'Old Name', 'status' => 1, 'image' => $this->webp('cover')]);
        $cat = \App\Models\DynamicFrameCategory::firstOrFail();
        $this->post('/dynamic-frame/frames', ['category_id' => $cat->id, 'status' => 1, 'aspect_ratio' => '1:1', 'zip' => $this->dynZip('a.zip'), 'thumbnail' => $this->webp('b')]);
        $dyn = \App\Models\DynamicFrame::firstOrFail();
        $this->assertFileExists(public_path($dyn->fileRelPath('zip')));

        // Rename the category → the whole folder (cover + item files) follows.
        $this->put("/dynamic-frame/categories/{$cat->id}", ['name' => 'New Name', 'status' => 1])
            ->assertSessionDoesntHaveErrors();
        $cat->refresh();
        $dyn->refresh();
        $this->assertSame('New Name', $cat->name);
        $this->assertFileExists(public_path($cat->imageRelPath()));               // cover moved
        $this->assertStringContainsString('/New Name/', $dyn->fileRelPath('zip'));
        $this->assertFileExists(public_path($dyn->fileRelPath('zip')));           // item moved
        $this->assertFileDoesNotExist(public_path('upload/dynamic-frame/Old Name/cover.webp'));
    }

    public function test_get_categories_previews_latest_five_items(): void
    {
        $this->actingAs($this->admin);
        $this->postCategory('/dynamic-frame/categories', ['app_ids' => [$this->mobileApp->id], 'name' => 'Preview', 'status' => 1, 'image' => $this->webp('c')]);
        $cat = \App\Models\DynamicFrameCategory::firstOrFail();

        // 7 items (one inactive) → preview should return the 5 latest ACTIVE, newest first.
        for ($i = 1; $i <= 7; $i++) {
            $this->post('/dynamic-frame/frames', [
                'category_id' => $cat->id, 'status' => $i === 2 ? 0 : 1, 'aspect_ratio' => '1:1',
                'zip' => $this->dynZip("f{$i}.zip"), 'thumbnail' => $this->webp("t{$i}"),
            ]);
        }

        $res  = $this->postJson('/api/v1/dynamic-frame/getCategories', ['package_name' => 'com.test.demo', 'platform' => 'android'], $this->bearer())->assertOk();
        $prev = $res->json('data.0.items');
        $this->assertCount(5, $prev);                                   // capped at 5
        $this->assertSame($res->json('data.0.items_count'), 6);         // 6 active in total
        $ids = array_column($prev, 'id');
        $this->assertSame($ids, collect($ids)->sortDesc()->values()->all()); // newest first
    }

    public function test_category_order_is_set_from_index_popup_and_used_by_api(): void
    {
        $this->actingAs($this->admin);

        foreach (['Alpha', 'Beta', 'Gamma'] as $name) {
            $this->postCategory('/ai-image/categories', ['app_ids' => [$this->mobileApp->id], 'name' => $name, 'status' => 1, 'image' => $this->webp()]);
        }
        $byName = fn ($n) => \App\Models\AiImageCategory::where('name', $n)->value('id');

        // A new category shows FIRST by default (newest on top).
        $this->assertSame('Gamma', $this->postJson('/api/v1/ai-image/getCategories', ['package_name' => 'com.test.demo', 'platform' => 'android'], $this->bearer())->json('data.0.name'));

        // Set a custom order via the Index popup: Beta, Gamma, Alpha.
        $this->postJson('/ai-image/categories/reorder', ['order' => [$byName('Beta'), $byName('Gamma'), $byName('Alpha')]])
            ->assertJson(['success' => true]);

        $names = collect($this->postJson('/api/v1/ai-image/getCategories', ['package_name' => 'com.test.demo', 'platform' => 'android'], $this->bearer())->json('data'))->pluck('name')->all();
        $this->assertSame(['Beta', 'Gamma', 'Alpha'], $names);

        // A brand-new category jumps to the front again (sort_order 0 < the ordered ones).
        $this->postCategory('/ai-image/categories', ['app_ids' => [$this->mobileApp->id], 'name' => 'Fresh', 'status' => 1, 'image' => $this->webp()]);
        $this->assertSame('Fresh', $this->postJson('/api/v1/ai-image/getCategories', ['package_name' => 'com.test.demo', 'platform' => 'android'], $this->bearer())->json('data.0.name'));
    }

    public function test_items_list_shows_newest_add_or_edit_first(): void
    {
        $this->actingAs($this->admin);
        $this->postCategory('/ai-image/categories', ['app_ids' => [$this->mobileApp->id], 'name' => 'C', 'status' => 1, 'image' => $this->webp()]);
        $cat = \App\Models\AiImageCategory::firstOrFail();

        foreach (['one', 'two', 'three'] as $p) {
            $this->post('/ai-image/images', ['category_id' => $cat->id, 'status' => 1, 'prompt' => $p, 'image' => $this->webp()]);
        }
        $first = \App\Models\AiImage::where('prompt', 'one')->firstOrFail();

        // Newest add is on top.
        $this->assertSame('three', \App\Models\AiImage::query()->orderByDesc('updated_at')->orderByDesc('id')->first()->prompt);

        // Editing the oldest bumps it to the top (updated_at).
        $this->travel(1)->second();
        $this->put('/ai-image/images/' . $first->id, ['category_id' => $cat->id, 'status' => 1, 'prompt' => 'one-edited']);
        $topId = \App\Models\AiImage::query()->orderByDesc('updated_at')->orderByDesc('id')->first()->id;
        $this->assertSame($first->id, $topId);
    }

    public function test_non_webp_images_are_rejected(): void
    {
        $this->actingAs($this->admin);
        $png = UploadedFile::fake()->image('x.png', 100, 100);
        $jpg = UploadedFile::fake()->image('x.jpg', 100, 100);

        // Category image must be webp.
        $this->postCategory('/ai-image/categories', ['app_ids' => [$this->mobileApp->id], 'name' => 'Cat', 'status' => 1, 'image' => $png])
            ->assertSessionHasErrors('image');

        // AI image (single field) must be webp.
        $cat = \App\Models\AiImageCategory::create(['name' => 'C', 'image' => 'upload/x.webp', 'status' => true]);
        $cat->apps()->attach($this->mobileApp->id);
        $this->post('/ai-image/images', ['category_id' => $cat->id, 'status' => 1, 'prompt' => 'p', 'image' => $png])
            ->assertSessionHasErrors('image');

        // Pair-gallery frames (Frame + Template) must be webp.
        $fc = \App\Models\FrameCategory::create(['name' => 'F', 'image' => 'upload/x.webp', 'status' => true]);
        $fc->apps()->attach($this->mobileApp->id);
        $this->post('/frame/frames', ['category_id' => $fc->id, 'status' => 1] + $this->pairNew([$png], [$this->webp()]))
            ->assertSessionHasErrors('frame_files.0');

        $tc = \App\Models\TemplateCategory::create(['name' => 'T', 'image' => 'upload/x.webp', 'status' => true]);
        $tc->apps()->attach($this->mobileApp->id);
        $this->post('/template/templates', ['category_id' => $tc->id, 'status' => 1] + $this->pairNew([$this->webp()], [$jpg], [1]))
            ->assertSessionHasErrors('thumb_files.0');

        $bc = \App\Models\BabyBackdropCategory::create(['name' => 'B', 'image' => 'upload/x.webp', 'orientation' => 'portrait', 'status' => true]);
        $bc->apps()->attach($this->mobileApp->id);
        $this->post('/baby-backdrop/backdrops', ['category_id' => $bc->id, 'status' => 1, 'new_images' => [$png]])
            ->assertSessionHasErrors('new_images.0');

        // A webp still succeeds (template pair + frame pair).
        $this->post('/template/templates', ['category_id' => $tc->id, 'status' => 1] + $this->pairNew([$this->webp()], [$this->webp()], [3]))
            ->assertSessionDoesntHaveErrors();
        $this->post('/frame/frames', ['category_id' => $fc->id, 'status' => 1] + $this->pairNew([$this->webp()], [$this->webp()]))
            ->assertSessionDoesntHaveErrors();
    }

    public function test_same_asset_name_in_category_gets_timestamp(): void
    {
        $this->actingAs($this->admin);
        $this->postCategory('/frame/categories', ['app_ids' => [$this->mobileApp->id], 'name' => 'Dup', 'status' => 1, 'image' => $this->webp('c')]);
        $cat = \App\Models\FrameCategory::firstOrFail();

        // ADD: two frames with the SAME filename in one submit → 2nd gets a timestamp.
        $this->post('/frame/frames', ['category_id' => $cat->id, 'status' => 1]
            + $this->pairNew([$this->webp('rose'), $this->webp('rose')], [$this->webp('t'), $this->webp('t')]))
            ->assertSessionDoesntHaveErrors();

        $frame = \App\Models\Frame::firstOrFail();
        $this->assertSame('rose.webp', $frame->images[0]['frame']);
        $this->assertNotSame('rose.webp', $frame->images[1]['frame']);
        $this->assertMatchesRegularExpression('/^rose_\d{14}/', $frame->images[1]['frame']); // rose_YYYYMMDDHHMMSS
        // Thumbnails with the same name are timestamped too (separate folder).
        $this->assertSame('t.webp', $frame->images[0]['thumbnail']);
        $this->assertMatchesRegularExpression('/^t_\d{14}/', $frame->images[1]['thumbnail']);

        // EDIT: keep the 2 existing + add another "rose.webp" → also timestamped, originals kept.
        $this->put('/frame/frames/' . $frame->id, [
            'category_id' => $cat->id, 'status' => 1,
            'slots' => [0 => '0', 1 => '1', 2 => 'new'],
            'frame_files' => [2 => $this->webp('rose')], 'thumb_files' => [2 => $this->webp('t')],
        ])->assertSessionDoesntHaveErrors();
        $frame->refresh();
        $this->assertCount(3, $frame->images);
        $this->assertSame('rose.webp', $frame->images[0]['frame']);            // original untouched
        $this->assertMatchesRegularExpression('/^rose_\d{14}/', $frame->images[2]['frame']);

        // Every stored file really exists (none overwrote another).
        foreach ($frame->imageRelPaths() as $rel) {
            $this->assertFileExists(public_path($rel));
        }
    }

    public function test_frame_pairs_frame_with_thumbnail_and_api(): void
    {
        $this->actingAs($this->admin);
        $this->postCategory('/frame/categories', ['app_ids' => [$this->mobileApp->id], 'name' => 'Pairs', 'status' => 1, 'image' => $this->webp('c')]);
        $cat = \App\Models\FrameCategory::firstOrFail();

        // Add two frames, each with its thumbnail, in one go.
        $this->post('/frame/frames', ['category_id' => $cat->id, 'status' => 1]
            + $this->pairNew([$this->webp('rose'), $this->webp('tulip')], [$this->webp('rose-t'), $this->webp('tulip-t')]))
            ->assertSessionDoesntHaveErrors();

        $frame = \App\Models\Frame::firstOrFail();
        $this->assertCount(2, $frame->images);
        $this->assertSame('rose.webp', $frame->images[0]['frame']);
        $this->assertSame('rose-t.webp', $frame->images[0]['thumbnail']);
        $this->assertFileExists(public_path('upload/frame/Pairs/frame/rose.webp'));
        $this->assertFileExists(public_path('upload/frame/Pairs/thumbnail/rose-t.webp'));

        // A new row with a frame but no thumbnail is rejected.
        $this->post('/frame/frames/' . $frame->id, [
            '_method' => 'PUT', 'category_id' => $cat->id, 'status' => 1,
            'slots' => [0 => '0', 1 => '1', 2 => 'new'], 'frame_files' => [2 => $this->webp('x')], 'thumb_files' => [],
        ])->assertSessionHasErrors('frame_files');

        // API returns frame_url + thumbnail_url for every frame.
        $api = $this->postJson('/api/v1/frame/getFramesByCategory', ['package_name' => 'com.test.demo', 'category_id' => $cat->id], $this->bearer())->assertOk();
        $api->assertJsonCount(2, 'data')
            ->assertJsonStructure(['data' => [['frame_url', 'thumbnail_url']]]);
        $this->assertStringContainsString('/frame/Pairs/frame/', $api->json('data.0.frame_url'));
        $this->assertStringContainsString('/frame/Pairs/thumbnail/', $api->json('data.0.thumbnail_url'));

        // Keeping the 2 existing + adding 1 new → 3 entries, originals untouched.
        $this->put('/frame/frames/' . $frame->id, [
            'category_id' => $cat->id, 'status' => 1,
            'slots' => [0 => '0', 1 => '1', 2 => 'new'],
            'frame_files' => [2 => $this->webp('lily')], 'thumb_files' => [2 => $this->webp('lily-t')],
        ])->assertSessionDoesntHaveErrors();
        $frame->refresh();
        $this->assertCount(3, $frame->images); // 2 kept + 1 new
        $this->assertFileExists(public_path('upload/frame/Pairs/frame/rose.webp'));  // originals untouched
        $this->assertFileExists(public_path('upload/frame/Pairs/frame/lily.webp'));  // new one added
    }

    public function test_pair_edit_can_replace_and_reorder(): void
    {
        $this->actingAs($this->admin);
        $this->postCategory('/frame/categories', ['app_ids' => [$this->mobileApp->id], 'name' => 'RR', 'status' => 1, 'image' => $this->webp('c')]);
        $cat = \App\Models\FrameCategory::firstOrFail();
        $this->post('/frame/frames', ['category_id' => $cat->id, 'status' => 1]
            + $this->pairNew([$this->webp('a'), $this->webp('b')], [$this->webp('at'), $this->webp('bt')]));
        $frame = \App\Models\Frame::firstOrFail();
        $this->assertSame(['a.webp', 'b.webp'], array_column($frame->images, 'frame'));

        // Reorder (b, a) and replace entry b's frame with "new".
        $this->put('/frame/frames/' . $frame->id, [
            'category_id' => $cat->id, 'status' => 1,
            'slots' => [0 => '1', 1 => '0'],                 // b first, a second
            'frame_files' => [0 => $this->webp('newb')],     // replace b's frame
        ])->assertSessionDoesntHaveErrors();
        $frame->refresh();
        $this->assertSame(['newb.webp', 'a.webp'], array_column($frame->images, 'frame')); // reordered + replaced
        $this->assertFileDoesNotExist(public_path('upload/frame/RR/frame/b.webp'));        // old frame deleted
        $this->assertFileExists(public_path('upload/frame/RR/frame/newb.webp'));
        $this->assertFileExists(public_path('upload/frame/RR/frame/a.webp'));
    }

    public function test_gallery_display_order_matches_api_order(): void
    {
        $this->actingAs($this->admin);
        $this->postCategory('/frame/categories', ['app_ids' => [$this->mobileApp->id], 'name' => 'Seq', 'status' => 1, 'image' => $this->webp('c')]);
        $cat = \App\Models\FrameCategory::firstOrFail();

        // Add two frames in one go: rose, then tulip.
        $this->post('/frame/frames', ['category_id' => $cat->id, 'status' => 1]
            + $this->pairNew([$this->webp('rose'), $this->webp('tulip')], [$this->webp('rose-t'), $this->webp('tulip-t')]))
            ->assertSessionDoesntHaveErrors();

        $frame    = \App\Models\Frame::firstOrFail();
        $stored   = array_column($frame->images, 'frame');            // raw array order (what admin shows)
        $display  = array_map('basename', array_map('urldecode', $frame->frameUrls())); // admin list order

        $items    = $this->postJson('/api/v1/frame/getFramesByCategory', ['package_name' => 'com.test.demo', 'category_id' => $cat->id], $this->bearer())->assertOk();
        $itemSeq  = array_map(fn ($u) => basename(urldecode(parse_url($u, PHP_URL_PATH))), $items->json('data.*.frame_url'));

        $cats     = $this->postJson('/api/v1/frame/getCategories', ['package_name' => 'com.test.demo', 'platform' => 'android'], $this->bearer())->assertOk();
        $prevSeq  = array_map(fn ($u) => basename(urldecode(parse_url($u, PHP_URL_PATH))), $cats->json('data.0.items.*.frame_url'));

        // Admin display, items API and getCategories preview are all in the SAME order as the stored array.
        $this->assertSame(['rose.webp', 'tulip.webp'], $stored);
        $this->assertSame($stored, $display, 'admin display order diverged from stored order');
        $this->assertSame($stored, $itemSeq, 'items API order diverged from admin display');
        $this->assertSame($stored, $prevSeq, 'getCategories preview order diverged from admin display');

        // Editing in a new frame at the top (slot order) keeps every surface in lockstep.
        $this->put('/frame/frames/' . $frame->id, [
            'category_id' => $cat->id, 'status' => 1,
            'slots' => [0 => 'new', 1 => '0', 2 => '1'],
            'frame_files' => [0 => $this->webp('lily')], 'thumb_files' => [0 => $this->webp('lily-t')],
        ])->assertSessionDoesntHaveErrors();
        $frame->refresh();

        $itemSeq2 = array_map(fn ($u) => basename(urldecode(parse_url($u, PHP_URL_PATH))),
            $this->postJson('/api/v1/frame/getFramesByCategory', ['package_name' => 'com.test.demo', 'category_id' => $cat->id], $this->bearer())->json('data.*.frame_url'));
        $this->assertSame(['lily.webp', 'rose.webp', 'tulip.webp'], array_column($frame->images, 'frame'));
        $this->assertSame(array_column($frame->images, 'frame'), $itemSeq2); // new frame first, API agrees
    }

    public function test_backdrop_order_controls_sequence_and_api(): void
    {
        $this->actingAs($this->admin);
        $this->postCategory('/baby-backdrop/categories', ['app_ids' => [$this->mobileApp->id], 'name' => 'Seq', 'status' => 1, 'orientation' => 'portrait', 'image' => $this->webp('cover')]);
        $cat = \App\Models\BabyBackdropCategory::firstOrFail();

        // Add two images: a, then b.
        $this->post('/baby-backdrop/backdrops', ['category_id' => $cat->id, 'status' => 1, 'new_images' => [$this->webp('a'), $this->webp('b')]])
            ->assertSessionDoesntHaveErrors();
        $rec = \App\Models\BabyBackdrop::firstOrFail();
        $this->assertSame(['a.webp', 'b.webp'], $rec->images);

        // Edit with an explicit order: new image "c" first, then existing b (index 1), then a (index 0).
        $this->put('/baby-backdrop/backdrops/' . $rec->id, [
            'category_id' => $cat->id, 'status' => 1,
            'new_images'  => [$this->webp('c')],
            'order'       => ['n:0', 'e:1', 'e:0'],
        ])->assertSessionDoesntHaveErrors();
        $rec->refresh();
        $this->assertSame(['c.webp', 'b.webp', 'a.webp'], $rec->images); // exact sequence the editor set

        // The items API returns that same sequence.
        $seq = array_map(fn ($u) => basename(urldecode(parse_url($u, PHP_URL_PATH))),
            $this->postJson('/api/v1/baby-backdrop/getBackdropsByCategory', ['package_name' => 'com.test.demo', 'category_id' => $cat->id], $this->bearer())->json('data'));
        $this->assertSame(['c.webp', 'b.webp', 'a.webp'], $seq);

        // Every stored file still exists.
        foreach ($rec->imageRelPaths() as $rel) {
            $this->assertFileExists(public_path($rel));
        }
    }

    public function test_api_list_has_no_error_response_block(): void
    {
        $this->actingAs($this->admin);
        $this->get('/api-list')->assertOk()->assertDontSee('Error responses');
    }

    public function test_secure_media_streams_by_token_only(): void
    {
        $this->actingAs($this->admin);
        $this->postCategory('/frame/categories', ['app_ids' => [$this->mobileApp->id], 'name' => 'Cat', 'status' => 1, 'image' => $this->webp()]);

        $html = $this->get('/frame/categories')->getContent();
        $this->assertMatchesRegularExpression('~/secure-media\?token=[\w-]+~', $html);
        preg_match('~/secure-media\?token=([\w-]+)~', $html, $m);

        $this->get('/secure-media?token=' . $m[1])->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->get('/secure-media?token=tampered')->assertForbidden();
        auth()->logout();
        $this->get('/secure-media?token=' . $m[1])->assertRedirect('/login');
    }

    public function test_public_api_serves_media_through_token_gate_without_session(): void
    {
        // The app-facing gate is on for this test (off by default in phpunit.xml).
        config(['admin.api_media_security' => true]);

        // Admin creates a backdrop set with one real image.
        $this->actingAs($this->admin);
        $this->postCategory('/baby-backdrop/categories', ['app_ids' => [$this->mobileApp->id], 'name' => 'Gate', 'status' => 1, 'orientation' => 'portrait', 'image' => $this->webp('cover')]);
        $cat = \App\Models\BabyBackdropCategory::firstOrFail();
        $this->post('/baby-backdrop/backdrops', ['category_id' => $cat->id, 'status' => 1, 'new_images' => [$this->webp('secret')]])
            ->assertSessionDoesntHaveErrors();

        // The API hands the app a "/media?token=..." URL — never the real "/upload/..." path or filename.
        auth()->logout();
        $urls = $this->postJson('/api/v1/baby-backdrop/getBackdropsByCategory',
            ['package_name' => 'com.test.demo', 'category_id' => $cat->id], $this->bearer())->json('data');
        $this->assertNotEmpty($urls);
        $this->assertStringContainsString('/media?token=', $urls[0]);
        $this->assertStringNotContainsString('/upload/', $urls[0]);
        $this->assertStringNotContainsString('secret', $urls[0]);

        // That gate streams the image to the app by token alone, with NO admin session.
        // A native app image loader sends no Sec-Fetch header → it works.
        parse_str((string) parse_url($urls[0], PHP_URL_QUERY), $q);
        $this->get('/media?token=' . $q['token'])->assertOk()->assertHeader('Content-Type', 'image/webp');

        // Opening the SAME URL in a browser tab (Sec-Fetch-Mode: navigate) is refused.
        $this->get('/media?token=' . $q['token'], ['Sec-Fetch-Mode' => 'navigate'])->assertForbidden();

        // A missing or tampered token is refused (what a pasted/guessed URL hits).
        $this->get('/media')->assertForbidden();
        $this->get('/media?token=tampered')->assertForbidden();
    }

    public function test_api_token_can_be_regenerated(): void
    {
        $this->actingAs($this->admin);
        $old = Setting::apiToken();
        $this->get('/api-list')->assertOk()->assertSee('getFramesByCategory');
        $this->post('/api-list/token')->assertSessionHas('success');

        $this->postJson('/api/v1/frame/getCategories', ['package_name' => 'com.test.demo', 'platform' => 'android'], ['Authorization' => "Bearer {$old}"])->assertUnauthorized();
        $this->postJson('/api/v1/frame/getCategories', ['package_name' => 'com.test.demo', 'platform' => 'android'], $this->bearer())->assertOk();
        $this->get('/api-list/postman')->assertOk()->assertJsonPath('item.0.name', 'Frame');
    }

    public function test_ai_video_missing_thumbnail_can_be_filled_later(): void
    {
        $this->actingAs($this->admin);
        $cat = \App\Models\AiVideoCategory::create(['name' => 'V', 'image' => 'upload/x.webp', 'status' => true]);
        $cat->apps()->attach($this->mobileApp->id);
        $this->post('/ai-video/videos', ['category_id' => $cat->id, 'prompt' => 'p', 'video' => $this->video(), 'status' => 1])->assertSessionDoesntHaveErrors();
        $video = \App\Models\AiVideo::firstOrFail();
        $this->assertNull($video->thumbnail);

        $this->get('/ai-video/videos')->assertSee('data-missing-thumb', false);
        $this->post("/ai-video/videos/{$video->id}/thumbnail", ['thumbnail_data' => $this->pngDataUrl()])->assertJson(['success' => true]);
        $this->assertFileExists(public_path($video->fresh()->fileRelPath('thumbnail')));
    }

    // ── Sticker / Font / Doodle / Filter (ported from AI-collage-maker) ───────

    public function test_filter_csv_import_creates_links_and_reimports_without_duplicates(): void
    {
        $this->actingAs($this->admin);
        // An existing "Artistic" category in the demo app is reused, not duplicated.
        $artistic = \App\Models\FilterCategory::create(['name' => 'Artistic', 'status' => true]);
        $artistic->apps()->attach($this->mobileApp->id);

        $rows = [
            ['Category', 'Filter Name', 'Saturation', 'Brightness', 'Contrast', 'Red', 'Green', 'Blue', 'Type'],
            ['Artistic', 'Oil Canvas', '1.27', '-15', '1.53', '1.29', '1.1', '1.3', 'Free'],
            ['Artistic', 'Ink Sketch', '1.37', '-8', '1.19', '0.88', '1.11', '0.81', 'Pro'],
            ['Vintage', 'Old Film', '0.85', '', '1.2', '1.1', '1', '0.9', 'pro'],   // blank brightness → 0
            ['Vintage', '', '1', '0', '1', '1', '1', '1', 'Free'],                // no name → skipped
            ['Vintage', 'Burnt', '9', '0', '1', '1', '1', '1', 'Free'],           // saturation out of range → skipped
            ['', '', '', '', '', '', '', '', ''],                                  // blank line → ignored
        ];

        $this->get('/filter/filters/import')->assertOk()->assertSee('Import filters from CSV');
        $this->post('/filter/filters/import', ['app_ids' => [$this->mobileApp->id, $this->otherApp->id], 'csv' => $this->csv($rows, bom: true)])
            ->assertRedirect('/filter/filters')
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'Imported 3 filters (3 new, 0 updated) into 2 categories')
                && str_contains($m, '2 rows skipped'));

        $this->assertSame(2, \App\Models\FilterCategory::count());           // Artistic reused + Vintage created
        $vintage = \App\Models\FilterCategory::where('name', 'Vintage')->firstOrFail();
        $this->assertNull($vintage->image);                                   // image added later
        $this->assertEqualsCanonicalizing([$this->mobileApp->id, $this->otherApp->id], $vintage->apps->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$this->mobileApp->id, $this->otherApp->id], $artistic->fresh()->apps->pluck('id')->all());

        $ink = \App\Models\Filter::where('name', 'Ink Sketch')->firstOrFail();
        $this->assertTrue($ink->is_paid);
        $this->assertEqualsWithDelta(0.88, $ink->red, 1e-9);
        $old = \App\Models\Filter::where('name', 'Old Film')->firstOrFail();
        $this->assertTrue($old->is_paid);                                     // "pro" (any case) = paid
        $this->assertEqualsWithDelta(0.0, $old->brightness, 1e-9);

        // Re-import with a changed value: updates in place, no duplicates.
        $rows[1][2] = '1.5';
        $this->post('/filter/filters/import', ['app_ids' => [$this->mobileApp->id], 'csv' => $this->csv($rows)])
            ->assertSessionHas('success', fn ($m) => str_contains($m, '(0 new, 3 updated)'));
        $this->assertSame(3, \App\Models\Filter::count());
        $this->assertEqualsWithDelta(1.5, \App\Models\Filter::where('name', 'Oil Canvas')->value('saturation'), 1e-9);

        // Imported filters are served by the API like any other.
        $res = $this->postJson('/api/v1/filter/getCategories', ['package_name' => 'com.test.other', 'platform' => 'android'], $this->bearer())->assertOk();
        $this->assertEqualsCanonicalizing(['Artistic', 'Vintage'], array_column($res->json('data'), 'name'));
        $this->postJson('/api/v1/filter/getFiltersByCategory', ['category_id' => $vintage->id], $this->bearer())
            ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.name', 'Old Film');
    }

    public function test_filter_csv_import_rejects_bad_input(): void
    {
        $this->actingAs($this->admin);
        $good = [['Category', 'Filter Name', 'Saturation', 'Brightness', 'Contrast', 'Red', 'Green', 'Blue'], ['A', 'B', '1', '0', '1', '1', '1', '1']];

        // No app chosen / no file / wrong extension.
        $this->post('/filter/filters/import', ['csv' => $this->csv($good)])->assertSessionHasErrors('app_ids');
        $this->post('/filter/filters/import', ['app_ids' => [$this->mobileApp->id]])->assertSessionHasErrors('csv');
        $this->post('/filter/filters/import', ['app_ids' => [$this->mobileApp->id], 'csv' => $this->csv($good, 'filters.xlsx')])->assertSessionHasErrors('csv');
        // Missing required columns → nothing imported.
        $this->post('/filter/filters/import', ['app_ids' => [$this->mobileApp->id], 'csv' => $this->csv([['Category', 'Filter Name'], ['A', 'B']])])
            ->assertSessionHasErrors(['csv' => 'Missing column(s): saturation, brightness, contrast, red, green, blue. Expected: Category, Filter Name, Saturation, Brightness, Contrast, Red, Green, Blue, Type.']);
        $this->assertSame(0, \App\Models\Filter::count());
        // A file with only the header.
        $this->post('/filter/filters/import', ['app_ids' => [$this->mobileApp->id], 'csv' => $this->csv([$good[0]])])->assertSessionHasErrors('csv');
        // Type column is optional → Free.
        $this->post('/filter/filters/import', ['app_ids' => [$this->mobileApp->id], 'csv' => $this->csv($good)])->assertSessionHas('success');
        $this->assertFalse(\App\Models\Filter::firstOrFail()->is_paid);
    }

    public function test_sticker_category_paid_flag_is_saved_toggled_and_returned(): void
    {
        $this->actingAs($this->admin);
        $this->postCategory('/sticker/categories', ['app_ids' => [$this->mobileApp->id], 'name' => 'Emoji', 'status' => 1, 'is_paid' => 1, 'image' => $this->webp()])
            ->assertRedirect('/sticker/categories');
        $cat = \App\Models\StickerCategory::firstOrFail();
        $this->assertTrue($cat->is_paid);
        $this->get('/sticker/categories')->assertOk()->assertSee('data-field="is_paid"', false)->assertSee('Paid');
        $this->get("/sticker/categories/{$cat->id}/edit")->assertOk()->assertSee('name="is_paid"', false);

        // getCategories carries the pack's Free/Paid flag.
        $six = array_map(fn ($n) => $this->webp("s{$n}"), range(1, 6));
        $this->post('/sticker/stickers', ['category_id' => $cat->id, 'status' => 1, 'new_images' => $six])->assertSessionDoesntHaveErrors();
        $this->postJson('/api/v1/sticker/getCategories', ['package_name' => 'com.test.demo', 'platform' => 'android'], $this->bearer())
            ->assertJsonPath('data.0.is_paid', true)
            // items_count = the 6 stickers (not the 1 record holding them); preview still capped at 5.
            ->assertJsonPath('data.0.items_count', 6)->assertJsonCount(5, 'data.0.items');
        $this->postJson('/api/v1/sticker/getStickersByCategory', ['category_id' => $cat->id], $this->bearer())->assertJsonPath('total', 6);

        // Toggle from the list flips it; status toggling still works.
        $this->post("/sticker/categories/{$cat->id}/toggle", ['field' => 'is_paid'])->assertJson(['value' => false]);
        $this->assertFalse($cat->fresh()->is_paid);
        $this->post("/sticker/categories/{$cat->id}/toggle")->assertJson(['value' => false]);
        $this->assertFalse($cat->fresh()->status);

        // Modules without a category-level paid flag refuse it, and don't expose it in the API.
        $frameCat = \App\Models\FrameCategory::create(['name' => 'F', 'status' => true]);
        $this->post("/frame/categories/{$frameCat->id}/toggle", ['field' => 'is_paid'])->assertStatus(422);
        $this->assertArrayNotHasKey('is_paid', $frameCat->fresh()->toApiArray());
        $this->get('/frame/categories')->assertOk()->assertDontSee('data-field="is_paid"', false);
    }

    public function test_font_doodle_filter_validation(): void
    {
        $this->actingAs($this->admin);
        $filter = \App\Models\FilterCategory::create(['name' => 'Warm', 'status' => true]);

        // Font (flat — no category field): only .ttf / .otf; .otf works.
        $this->post('/font/fonts', ['name' => 'X', 'file' => $this->font('evil.php')])
            ->assertSessionHasErrors(['file' => 'Only .ttf or .otf font files are allowed.']);
        $this->post('/font/fonts', ['name' => 'X'])->assertSessionHasErrors('file')->assertSessionDoesntHaveErrors('category_id');
        $this->post('/font/fonts', ['name' => '', 'file' => $this->font()])->assertSessionHasErrors('name');
        $this->post('/font/fonts', ['name' => 'Lobster', 'file' => $this->font('Lobster.otf'), 'status' => 1])
            ->assertSessionDoesntHaveErrors();
        $saved = \App\Models\Font::firstOrFail();
        $this->assertSame('Lobster.otf', $saved->file);
        $this->assertNull($saved->preview);                                   // preview is optional
        $this->assertFalse($saved->is_paid);

        // Doodle (flat): type must be line|image, image must be webp.
        $this->post('/doodle/doodles', ['name' => 'S', 'doodle_type' => 'sticker', 'image' => $this->webp()])
            ->assertSessionHasErrors('doodle_type');
        $this->post('/doodle/doodles', ['name' => 'S', 'doodle_type' => 'image', 'image' => $this->font('a.png')])
            ->assertSessionHasErrors('image');
        $this->post('/doodle/doodles', ['name' => 'S', 'doodle_type' => 'image'])->assertSessionHasErrors('image');

        // Filter: values must be numeric and in range.
        $base = ['category_id' => $filter->id, 'name' => 'W', 'saturation' => 1, 'brightness' => 0, 'contrast' => 1, 'red' => 1, 'green' => 1, 'blue' => 1];
        $this->post('/filter/filters', ['brightness' => 300] + $base)->assertSessionHasErrors('brightness');
        $this->post('/filter/filters', ['saturation' => 'abc'] + $base)->assertSessionHasErrors('saturation');
        $this->post('/filter/filters', ['contrast' => -1] + $base)->assertSessionHasErrors('contrast');
        $this->post('/filter/filters', ['brightness' => -25, 'status' => 1] + $base)->assertSessionDoesntHaveErrors();

        // Paid/Free toggles from the item lists.
        $f = \App\Models\Filter::firstOrFail();
        $this->post("/filter/filters/{$f->id}/toggle", ['field' => 'is_paid'])->assertJson(['value' => true]);
        $this->post("/font/fonts/{$saved->id}/toggle", ['field' => 'is_paid'])->assertJson(['value' => true]);
        $this->post("/filter/filters/{$f->id}/toggle", ['field' => 'name'])->assertStatus(422);

        // Filter form has no live preview; the list still shows each filter's swatch.
        $this->get("/filter/filters/{$f->id}/edit")->assertOk()->assertSee('Adjustments')->assertDontSee('Live preview')->assertDontSee('Try on your own photo');
        $this->get('/filter/filters')->assertOk()->assertSee('class="flt-swatch"', false)->assertSee('Import CSV');
    }

    public function test_font_file_is_served_to_the_app_through_the_media_gate(): void
    {
        config(['admin.api_media_security' => true]);
        $this->actingAs($this->admin);
        $this->post('/font/fonts', ['name' => 'Pacifico', 'file' => $this->font(), 'status' => 1])->assertSessionDoesntHaveErrors();
        $font = \App\Models\Font::firstOrFail();
        $this->assignCategories($this->mobileApp, 'font', [$font->id])->assertSessionDoesntHaveErrors();

        // Admin list: the font is loaded through the session-protected admin route, never /upload.
        $list = $this->get('/font/fonts')->assertOk();
        $this->assertStringContainsString('/secure-media?token=', $list->getContent());
        $this->assertStringNotContainsString('upload/', $list->getContent());

        // App: the API hands out an opaque /media URL that streams the font without a session.
        auth()->logout();
        $url = $this->postJson('/api/v1/font/getFonts', ['package_name' => 'com.test.demo', 'platform' => 'android'], $this->bearer())->json('data.0.font_url');
        $this->assertStringContainsString('/media?token=', $url);
        $this->assertStringNotContainsString('Pacifico', $url);
        $this->get(substr($url, strpos($url, '/media')))->assertOk()->assertHeader('Content-Type', 'font/ttf');
    }

    // ── Flat modules: Font & Doodle have NO categories (as in AI-collage-maker) ──

    #[DataProvider('flatModules')]
    public function test_flat_module_end_to_end(string $module): void
    {
        $this->actingAs($this->admin);
        $cfg   = ModuleRegistry::get($module);
        $slug  = $cfg['item_slug'];
        $model = $cfg['item_model'];
        [$create, $change] = $this->flatPayload($module);

        // No categories anywhere: no Category screen, no getCategories, no category field, no sidebar sub-menu.
        $this->get("/{$module}/categories")->assertNotFound();
        $this->postJson("/api/v1/{$module}/getCategories", ['package_name' => 'com.test.demo', 'platform' => 'android'], $this->bearer())->assertNotFound();
        $this->get("/{$module}/{$slug}/create")->assertOk()
            ->assertDontSee('name="category_id"', false)->assertSee('Apps are chosen from the App screen');
        $this->get('/dashboard')->assertOk()->assertDontSee("/{$module}/categories", false);

        // Create — files go to upload/{module}/… (no category folder).
        $this->post("/{$module}/{$slug}", ['status' => 1] + $create)->assertSessionDoesntHaveErrors()->assertRedirect("/{$module}/{$slug}");
        $item = $model::firstOrFail();
        foreach ($item->allFileRelPaths() as $rel) {
            $this->assertStringStartsWith("upload/{$module}/", $rel);
            $this->assertFileExists(public_path($rel));
        }

        // List: "Unassigned" until an app picks it; search works; no raw upload paths leak.
        $page = $this->get("/{$module}/{$slug}?search=" . urlencode($item->name))->assertOk()->assertSee($item->name)->assertSee('Unassigned');
        $this->assertStringNotContainsString('upload/', $page->getContent());
        $this->assertStringNotContainsString('upload/', $this->get("/{$module}/{$slug}/{$item->id}/edit")->assertOk()->getContent());
        $this->get("/{$module}/{$slug}?app_id={$this->mobileApp->id}")->assertOk()->assertDontSee('id-badge">' . $item->id . '<', false);

        // API before any app selects it → nothing.
        $endpoint = "/api/v1/{$module}/{$cfg['api_items']}";
        $api = fn (string $pkg = 'com.test.demo') => $this->postJson($endpoint, ['package_name' => $pkg, 'platform' => 'android'], $this->bearer());
        $api()->assertOk()->assertJsonPath('total', 0);

        // The app selects it in the App form popup (Font/Doodle card → list of items).
        $this->get("/apps/{$this->mobileApp->id}/edit")->assertOk()
            ->assertSee('"heading":"' . $cfg['item_title'] . '"', false)->assertSee('"name":"' . $item->name . '"', false);
        $this->assignCategories($this->mobileApp, $module, [$item->id])->assertSessionDoesntHaveErrors();
        $this->get("/{$module}/{$slug}?app_id={$this->mobileApp->id}")->assertSee('id-badge">' . $item->id . '<', false);
        $this->get("/{$module}/{$slug}/{$item->id}/edit")->assertSee('Served to 1 app');
        $this->get('/apps')->assertSee($cfg['title'] . ' · 1');

        // API: package_name + platform → that app's items with every field; other apps get none.
        $row = $api()->assertOk()->assertJsonPath('status', true)->assertJsonPath('total', 1)
            ->assertJsonPath('app.package_name', 'com.test.demo')->json('data.0');
        $this->assertSame($item->id, $row['id']);
        $this->assertTrue($row['is_paid']);
        $this->assertArrayNotHasKey('category_id', $row);
        if ($module === 'font') {
            $this->assertSame('Pacifico', $row['name']);
            $this->assertStringEndsWith('/upload/font/files/Pacifico.ttf', $row['font_url']);
            $this->assertStringContainsString('/upload/font/previews/', $row['preview_url']);
        } else {
            $this->assertSame('line', $row['doodle_type']);
            $this->assertStringContainsString('/upload/doodle/images/', $row['image_url']);
        }
        $api('com.test.other')->assertOk()->assertJsonPath('total', 0);
        $this->postJson($endpoint, ['package_name' => 'com.test.demo'], $this->bearer())->assertStatus(422);
        $this->postJson($endpoint, ['package_name' => 'com.nope', 'platform' => 'android'], $this->bearer())->assertNotFound();
        $this->postJson($endpoint, ['package_name' => 'com.test.demo', 'platform' => 'android'])->assertUnauthorized();

        // Toggles: inactive → hidden from the API; Free/Paid flips.
        $this->post("/{$module}/{$slug}/{$item->id}/toggle")->assertJson(['value' => false]);
        $api()->assertJsonPath('total', 0);
        $this->post("/{$module}/{$slug}/{$item->id}/toggle")->assertJson(['value' => true]);
        $this->post("/{$module}/{$slug}/{$item->id}/toggle", ['field' => 'is_paid'])->assertJson(['value' => false]);
        $this->post("/{$module}/{$slug}/{$item->id}/toggle", ['field' => 'name'])->assertStatus(422);

        // Update without new files keeps the files and the app link.
        $files = $item->allFileRelPaths();
        $this->post("/{$module}/{$slug}/{$item->id}", ['_method' => 'PUT', 'status' => 1] + $change)->assertSessionDoesntHaveErrors();
        $this->assertSame($change['name'], $item->fresh()->name);
        foreach ($files as $rel) {
            $this->assertFileExists(public_path($rel));
        }
        $api()->assertJsonPath('data.0.name', $change['name']);

        // Replacing the main file stores the new one and deletes the old one.
        $column = $module === 'font' ? 'file' : 'image';
        $oldRel = $item->fresh()->fileRelPath($column);
        $this->post("/{$module}/{$slug}/{$item->id}", ['_method' => 'PUT', 'status' => 1,
            $column => $module === 'font' ? $this->font('Lobster.ttf') : $this->webp('star')] + $change)->assertSessionDoesntHaveErrors();
        $this->assertFileDoesNotExist(public_path($oldRel));
        $this->assertFileExists(public_path($item->fresh()->fileRelPath($column)));

        // Delete: the files and the app link go too.
        $files = $item->fresh()->allFileRelPaths();
        $this->delete("/{$module}/{$slug}/{$item->id}")->assertSessionHas('success');
        $this->assertNull($item->fresh());
        foreach ($files as $rel) {
            $this->assertFileDoesNotExist(public_path($rel));
        }
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('app_category')->where('category_type', (new $model)->getMorphClass())->count());
        $api()->assertJsonPath('total', 0);
    }

    /** Drag-reorder on the flat Font / Doodle list: the order is saved and the API follows it. */
    #[DataProvider('flatModules')]
    public function test_flat_items_reorder_and_api_follows(string $module): void
    {
        $this->actingAs($this->admin);
        $cfg  = ModuleRegistry::get($module);
        $slug = $cfg['item_slug'];
        // Fresh uploads per item (an UploadedFile can only be sent once).
        $payload = fn (string $n) => $module === 'font'
            ? ['name' => $n, 'status' => 1, 'file' => $this->font()]
            : ['name' => $n, 'status' => 1, 'doodle_type' => 'line', 'image' => $this->webp($n)];

        // Three items, created oldest → newest.
        $ids = [];
        foreach (['Alpha', 'Beta', 'Gamma'] as $n) {
            $this->post("/{$module}/{$slug}", $payload($n))->assertSessionDoesntHaveErrors();
            $ids[$n] = $cfg['item_model']::where('name', $n)->value('id');
        }
        $this->assignCategories($this->mobileApp, $module, array_values($ids))->assertSessionDoesntHaveErrors();

        $apiNames = fn () => collect($this->postJson("/api/v1/{$module}/{$cfg['api_items']}",
            ['package_name' => 'com.test.demo', 'platform' => 'android'], $this->bearer())->json('data'))->pluck('name')->all();

        // Default: newest first.
        $this->assertSame(['Gamma', 'Beta', 'Alpha'], $apiNames());

        // Drag into Alpha, Beta, Gamma → saved and returned in that order (admin list too).
        $this->postJson("/{$module}/{$slug}/reorder", ['order' => [$ids['Alpha'], $ids['Beta'], $ids['Gamma']]])
            ->assertOk()->assertJson(['success' => true]);
        $this->assertSame(['Alpha', 'Beta', 'Gamma'], $apiNames());
        $this->get("/{$module}/{$slug}")->assertOk()->assertSeeInOrder(['Alpha', 'Beta', 'Gamma']);

        // A brand-new item (sort_order 0) shows first, ahead of the arranged ones.
        $this->post("/{$module}/{$slug}", $payload('Delta'))->assertSessionDoesntHaveErrors();
        $this->assignCategories($this->mobileApp, $module, array_values($cfg['item_model']::pluck('id')->all()))->assertSessionDoesntHaveErrors();
        $this->assertSame(['Delta', 'Alpha', 'Beta', 'Gamma'], $apiNames());
    }

    /** Drag-reorder on the Filter list: the saved order is what getFiltersByCategory returns. */
    public function test_filter_items_reorder_and_api_follows(): void
    {
        $this->actingAs($this->admin);
        $cat = \App\Models\FilterCategory::create(['name' => 'Warm', 'status' => true]);
        $neutral = ['saturation' => 1, 'brightness' => 0, 'contrast' => 1, 'red' => 1, 'green' => 1, 'blue' => 1];

        $ids = [];
        foreach (['One', 'Two', 'Three'] as $n) {
            $this->post('/filter/filters', ['category_id' => $cat->id, 'name' => $n, 'status' => 1] + $neutral)
                ->assertSessionDoesntHaveErrors();
            $ids[$n] = \App\Models\Filter::where('name', $n)->value('id');
        }

        $names = fn () => collect($this->postJson('/api/v1/filter/getFiltersByCategory', ['category_id' => $cat->id], $this->bearer())->json('data'))->pluck('name')->all();

        $this->assertSame(['Three', 'Two', 'One'], $names());                // newest first by default
        $this->postJson('/filter/filters/reorder', ['order' => [$ids['One'], $ids['Two'], $ids['Three']]])->assertOk();
        $this->assertSame(['One', 'Two', 'Three'], $names());                // now in the saved order

        // Non-sortable modules have no reorder endpoint.
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('frame.items.reorder'));
    }

    public function test_deleting_an_app_unlinks_its_fonts_but_keeps_them(): void
    {
        $this->actingAs($this->admin);
        $this->post('/font/fonts', ['name' => 'Shared Font', 'file' => $this->font(), 'status' => 1])->assertSessionDoesntHaveErrors();
        $font = \App\Models\Font::firstOrFail();
        $this->assignCategories($this->mobileApp, 'font', [$font->id])->assertSessionDoesntHaveErrors();
        $this->assignCategories($this->otherApp, 'font', [$font->id])->assertSessionDoesntHaveErrors();

        $this->delete("/apps/{$this->mobileApp->id}")->assertSessionHas('success');
        $this->assertNotNull($font->fresh());                                        // the font stays
        $this->assertFileExists(public_path($font->fileRelPath('file')));
        $this->assertSame([$this->otherApp->id], $font->fresh()->apps->pluck('id')->all()); // other app keeps it
        $this->postJson('/api/v1/font/getFonts', ['package_name' => 'com.test.other', 'platform' => 'android'], $this->bearer())
            ->assertJsonPath('total', 1);
    }

    // ── Categories are assigned from the App form (module → categories popup) ──

    public function test_app_form_picks_categories_per_module_and_the_api_follows(): void
    {
        $this->actingAs($this->admin);
        foreach (['frame' => 'Birthday', 'sticker' => 'Emoji', 'filter' => 'Warm'] as $module => $name) {
            $this->post("/{$module}/categories", ['name' => $name, 'status' => 1, 'image' => $this->webp()])->assertSessionDoesntHaveErrors();
        }
        $frame   = \App\Models\FrameCategory::firstOrFail();
        $sticker = \App\Models\StickerCategory::firstOrFail();
        $filter  = \App\Models\FilterCategory::firstOrFail();

        // The App form carries every module and its categories for the popup.
        $this->get('/apps/create')->assertOk()
            ->assertSee('Select categories')->assertSee('id="catModal"', false)->assertSee('name="categories_submitted"', false)
            ->assertSee('"title":"Sticker"', false)->assertSee('"name":"Emoji"', false);

        // Add an app with categories from two modules.
        $this->post('/apps', [
            'app_name' => 'Collage', 'package_name' => 'com.test.collage', 'platform' => 'ios', 'status' => 1,
            'categories_submitted' => 1, 'categories' => ['frame' => [$frame->id], 'sticker' => [$sticker->id]],
        ])->assertRedirect('/apps')->assertSessionHas('success');
        $app = MobileApp::where('package_name', 'com.test.collage')->firstOrFail();
        $this->assertSame([$frame->id], $app->categoriesOf('frame')->get()->modelKeys());
        $this->assertSame([$sticker->id], $app->categoriesOf('sticker')->get()->modelKeys());
        $this->assertSame([], $app->categoriesOf('filter')->get()->modelKeys());

        // The API (unchanged) serves exactly those, per module.
        $api = fn ($module) => $this->postJson("/api/v1/{$module}/getCategories", ['package_name' => 'com.test.collage', 'platform' => 'ios'], $this->bearer())->assertOk();
        $api('frame')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Birthday');
        $api('sticker')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Emoji');
        $api('filter')->assertJsonCount(0, 'data');

        // Edit shows them pre-selected; the apps list shows them too.
        $this->get("/apps/{$app->id}/edit")->assertOk()
            ->assertSee('"frame":[' . $frame->id . ']', false)->assertSee('"sticker":[' . $sticker->id . ']', false);
        $this->get('/apps')->assertSee('Frame · 1')->assertSee('Sticker · 1');

        // Re-save with only a filter → frame and sticker are deselected, filter selected.
        $base = ['app_name' => 'Collage', 'package_name' => 'com.test.collage', 'platform' => 'ios', 'status' => 1];
        $this->put("/apps/{$app->id}", $base + ['categories_submitted' => 1, 'categories' => ['filter' => [$filter->id]]])->assertSessionDoesntHaveErrors();
        $this->assertSame([], $app->categoriesOf('frame')->get()->modelKeys());
        $this->assertSame([], $app->categoriesOf('sticker')->get()->modelKeys());
        $this->assertSame([$filter->id], $app->categoriesOf('filter')->get()->modelKeys());
        $api('frame')->assertJsonCount(0, 'data');
        $api('filter')->assertJsonCount(1, 'data');

        // A save that doesn't include the picker leaves the links alone.
        $this->put("/apps/{$app->id}", ['app_name' => 'Collage 2'] + $base)->assertSessionDoesntHaveErrors();
        $this->assertSame([$filter->id], $app->categoriesOf('filter')->get()->modelKeys());
        $this->post("/apps/{$app->id}/toggle")->assertJson(['value' => false]);
        $this->assertSame([$filter->id], $app->categoriesOf('filter')->get()->modelKeys());

        // Linking from the app side doesn't disturb other apps' links.
        $this->assignCategories($this->mobileApp, 'frame', [$frame->id])->assertSessionDoesntHaveErrors();
        $this->assertSame([$filter->id], $app->categoriesOf('filter')->get()->modelKeys());
        $this->assertSame([$this->mobileApp->id], $frame->fresh()->apps->pluck('id')->all());
    }

    public function test_app_form_rejects_bad_category_picks_without_saving(): void
    {
        $this->actingAs($this->admin);
        foreach (['Birthday', 'birthday'] as $name) {   // same name, different case
            $this->post('/frame/categories', ['name' => $name, 'status' => 1, 'image' => $this->webp()])->assertSessionDoesntHaveErrors();
        }
        [$a, $b] = \App\Models\FrameCategory::orderBy('id')->get()->all();
        $new = ['app_name' => 'New', 'package_name' => 'com.test.new', 'platform' => 'android', 'status' => 1, 'categories_submitted' => 1];

        // Two categories with the same name in one module → error, and the app is NOT created.
        $this->from('/apps/create')->post('/apps', $new + ['categories' => ['frame' => [$a->id, $b->id]]])
            ->assertRedirect('/apps/create')
            ->assertSessionHasErrors(['categories.frame' => 'Frame: you picked more than one category named "Birthday". An app can have only one category with the same name — keep just one.']);
        $this->assertNull(MobileApp::where('package_name', 'com.test.new')->first());
        // The form comes back with the admin's picks still ticked.
        $this->get('/apps/create')->assertSee('"frame":[' . $a->id . ',' . $b->id . ']', false);

        // A category id that doesn't exist → error.
        $this->post('/apps', $new + ['categories' => ['frame' => [999999]]])->assertSessionHasErrors('categories.frame');
        $this->assertNull(MobileApp::where('package_name', 'com.test.new')->first());

        // Editing an existing app with a bad pick keeps its current links.
        $this->assignCategories($this->mobileApp, 'frame', [$a->id])->assertSessionDoesntHaveErrors();
        $this->assignCategories($this->mobileApp, 'frame', [$a->id, $b->id])->assertSessionHasErrors('categories.frame');
        $this->assertSame([$a->id], $this->mobileApp->categoriesOf('frame')->get()->modelKeys());

        // One valid pick works; unknown module keys are ignored.
        $this->post('/apps', $new + ['categories' => ['frame' => [$b->id], 'nope' => [1]]])->assertSessionDoesntHaveErrors();
        $this->assertSame([$b->id], MobileApp::where('package_name', 'com.test.new')->firstOrFail()->categoriesOf('frame')->get()->modelKeys());
    }

    public function test_category_form_no_longer_changes_app_links(): void
    {
        $this->actingAs($this->admin);
        $this->post('/frame/categories', ['name' => 'Linked', 'status' => 1, 'image' => $this->webp()]);
        $this->post('/frame/categories', ['name' => 'Second', 'status' => 1, 'image' => $this->webp()]);
        $this->post('/frame/categories', ['name' => 'Loose', 'status' => 1, 'image' => $this->webp()]);
        [$linked, $second, $loose] = \App\Models\FrameCategory::orderBy('id')->get()->all();
        $this->assignCategories($this->mobileApp, 'frame', [$linked->id, $second->id])->assertSessionDoesntHaveErrors();

        // Editing a category keeps its apps — even if an old client still sends app_ids.
        $this->put("/frame/categories/{$linked->id}", ['name' => 'Linked 2', 'status' => 1])->assertSessionDoesntHaveErrors();
        $this->put("/frame/categories/{$linked->id}", ['name' => 'Linked 2', 'status' => 1, 'app_ids' => []])->assertSessionDoesntHaveErrors();
        $this->assertSame([$this->mobileApp->id], $linked->fresh()->apps->pluck('id')->all());
        $this->get("/frame/categories/{$linked->id}/edit")->assertOk()
            ->assertDontSee('name="app_ids[]"', false)->assertSee('Served to 1 app')->assertSee('Apps → Edit app → Categories');

        // Renaming into a name another category already has in the same app is refused…
        $this->put("/frame/categories/{$second->id}", ['name' => 'Linked 2', 'status' => 1])
            ->assertSessionHasErrors(['name' => '"Linked 2" already exists for: Demo. Use a different name or app.']);
        // …but an unassigned category may take it (it isn't in any app yet).
        $this->put("/frame/categories/{$loose->id}", ['name' => 'Linked 2', 'status' => 1])->assertSessionDoesntHaveErrors();
        $this->get("/frame/categories/{$loose->id}/edit")->assertSee('Not assigned to any app yet');
        $this->get('/frame/categories/create')->assertSee('Apps are chosen from the App screen');
    }
}
