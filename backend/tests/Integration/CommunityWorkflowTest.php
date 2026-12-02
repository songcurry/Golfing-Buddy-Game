<?php

namespace Tests\Integration;

use App\Model\UserModel;
use App\Modules\Community\Model\CommentModel;
use App\Modules\Community\Model\PostModel;
use App\Modules\Community\Model\ReactionModel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class CommunityWorkflowTest extends TestCase
{
    private bool $started = false;

    private UserModel $owner;

    private UserModel $other;

    private string $city;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('BALLMATE_MYSQL_TESTS') !== '1') {
            $this->markTestSkipped('Requires local MySQL and upgrade-community.sql.');
        }
        if (config('database.connections.mysql.database') !== 'ballmate') {
            throw new \RuntimeException('Requires dedicated ballmate database.');
        }
        DB::beginTransaction();
        $this->started = true;
        Storage::fake('local');
        $this->owner = $this->player();
        $this->other = $this->player();
        $this->city = '社区测试-'.bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        if ($this->started) {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }
        parent::tearDown();
    }

    private function player(): UserModel
    {
        return UserModel::create(['name' => '社区测试球友', 'email' => 'community-'.bin2hex(random_bytes(8)).'@example.invalid', 'password' => 'unused-test-hash', 'position' => '不限']);
    }

    private function payload(array $changes = []): array
    {
        return array_replace(['title' => '社区球场推荐', 'category' => 'court', 'content' => '灯光和地板都很好，入口在南门。', 'city' => $this->city, 'court_name' => '测试球场', 'address' => '测试地址', 'latitude' => 31.2304, 'longitude' => 121.4737], $changes);
    }

    private function createPost(array $changes = []): int
    {
        return $this->actingAs($this->owner)->post('/api/community/posts', $this->payload($changes), ['Accept' => 'application/json'])->assertCreated()->json('data.id');
    }

    public function test_publish_with_six_photos_and_location_is_public_without_exposing_private_fields(): void
    {
        $images = [];
        for ($i = 0; $i < 6; $i++) {
            $images[] = UploadedFile::fake()->image("court-$i.jpg", 300, 400);
        }
        $id = $this->createPost(['images' => $images]);
        $this->postJson('/api/auth/logout')->assertOk();
        $response = $this->getJson("/api/community/posts/$id")->assertOk()->assertJsonPath('data.latitude', 31.2304)->assertJsonPath('data.is_liked', false)->assertJsonPath('data.is_author', false)->assertJsonCount(6, 'data.images')->assertJsonMissingPath('data.images_json')->assertJsonMissingPath('data.author.email')->assertJsonMissingPath('data.author.password');
        $this->get($response->json('data.images.0.url'))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get("/api/community/posts/$id/images/6")->assertNotFound();
        self::assertCount(6, Storage::disk('local')->allFiles('community'));
    }

    public function test_image_limits_reject_excessive_files_svg_and_oversized_uploads(): void
    {
        $this->actingAs($this->owner);
        foreach ([
            ['images' => array_fill(0, 7, UploadedFile::fake()->image('court.jpg'))],
            ['images' => [UploadedFile::fake()->create('script.svg', 1, 'image/svg+xml')]],
            ['images' => [UploadedFile::fake()->image('huge.jpg')->size(5121)]],
            ['images' => [UploadedFile::fake()->image('wide.jpg', 8001, 1)]],
        ] as $invalid) {
            $this->post('/api/community/posts', $this->payload($invalid), ['Accept' => 'application/json'])->assertUnprocessable();
        }
        self::assertCount(0, Storage::disk('local')->allFiles());
    }

    public function test_daily_post_can_omit_location_but_partial_or_invalid_coordinates_are_rejected(): void
    {
        $id = $this->createPost(['category' => 'daily', 'city' => '', 'court_name' => '', 'address' => '', 'latitude' => null, 'longitude' => null]);
        $this->getJson("/api/community/posts/$id")->assertOk()->assertJsonPath('data.latitude', null)->assertJsonCount(0, 'data.images');
        foreach ([['latitude' => 86], ['longitude' => 181], ['latitude' => null], ['longitude' => null]] as $invalid) {
            $this->post('/api/community/posts', $this->payload($invalid), ['Accept' => 'application/json'])->assertUnprocessable();
        }
    }

    public function test_likes_and_favorites_are_independent_owned_and_idempotent(): void
    {
        $id = $this->createPost();
        $this->actingAs($this->other);
        for ($i = 0; $i < 3; $i++) {
            $this->postJson("/api/community/posts/$id/likes", ['active' => true])->assertOk()->assertJsonPath('data.likes_count', 1)->assertJsonPath('data.is_liked', true)->assertJsonPath('data.is_saved', false);
        }
        $this->postJson("/api/community/posts/$id/favorites", ['active' => true])->assertOk()->assertJsonPath('data.favorites_count', 1)->assertJsonPath('data.is_saved', true);
        self::assertSame(2, ReactionModel::where('post_id', $id)->count());
        $like = ReactionModel::where('post_id', $id)->where('type', 'like')->firstOrFail();
        $this->postJson("/api/community/posts/$id/likes", ['active' => false])->assertOk()->assertJsonPath('data.likes_count', 0)->assertJsonPath('data.favorites_count', 1);
        $this->postJson("/api/community/posts/$id/likes", ['active' => false])->assertOk();
        $this->postJson("/api/community/posts/$id/likes", ['active' => true])->assertOk();
        self::assertSame($like->id, ReactionModel::where('post_id', $id)->where('type', 'like')->value('id'));
        $this->actingAs($this->owner)->getJson("/api/community/posts/$id")->assertJsonPath('data.is_liked', false)->assertJsonPath('data.is_saved', false)->assertJsonPath('data.likes_count', 1);
    }

    public function test_saving_is_private_and_personal_scopes_require_login(): void
    {
        $id = $this->createPost();
        $this->actingAs($this->other)->postJson("/api/community/posts/$id/favorites", ['active' => true])->assertOk();
        $this->getJson('/api/community/posts?scope=saved')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $id);
        $this->getJson('/api/community/posts?scope=mine')->assertJsonPath('meta.total', 0);
        $this->actingAs($this->owner)->getJson('/api/community/posts?scope=saved')->assertJsonPath('meta.total', 0);
        $this->getJson('/api/community/posts?scope=mine')->assertJsonPath('meta.total', 1);
        $this->postJson('/api/auth/logout')->assertOk();
        $this->getJson('/api/community/posts?scope=saved')->assertUnauthorized();
        $this->getJson('/api/community/posts?scope=mine')->assertUnauthorized();
    }

    public function test_comments_are_paginated_counted_and_can_only_be_deleted_by_their_author(): void
    {
        $id = $this->createPost();
        $this->actingAs($this->other);
        $commentId = $this->postJson("/api/community/posts/$id/comments", ['content' => '周末几点开门？'])->assertCreated()->assertJsonPath('data.is_author', true)->assertJsonMissingPath('data.author.email')->json('data.id');
        $this->actingAs($this->owner)->deleteJson("/api/community/posts/$id/comments/$commentId")->assertForbidden();
        for ($i = 0; $i < 16; $i++) {
            CommentModel::create(['post_id' => $id, 'user_id' => $this->owner->id, 'content' => "评论$i"]);
        }
        $this->getJson("/api/community/posts/$id/comments")->assertOk()->assertJsonPath('meta.total', 17)->assertJsonCount(15, 'data');
        $this->getJson("/api/community/posts/$id/comments?page=2")->assertJsonCount(2, 'data');
        $this->getJson("/api/community/posts/$id")->assertJsonPath('data.comments_count', 17);
        $this->actingAs($this->other)->deleteJson("/api/community/posts/$id/comments/$commentId")->assertOk();
        self::assertSame(0, CommentModel::findOrFail($commentId)->is_on);
        $this->getJson("/api/community/posts/$id")->assertJsonPath('data.comments_count', 16);
        $another = $this->createPost(['title' => '另一个帖子']);
        $this->deleteJson("/api/community/posts/$another/comments/$commentId")->assertNotFound();
    }

    public function test_filters_and_pagination_are_stable_and_literal_search_is_supported(): void
    {
        $id = $this->createPost(['title' => '100% 真实球场推荐']);
        for ($i = 0; $i < 16; $i++) {
            $this->createPost(['category' => 'tips', 'title' => "经验分享$i"]);
        }
        $base = '/api/community/posts?city='.urlencode($this->city);
        $this->getJson($base)->assertJsonPath('meta.total', 17)->assertJsonCount(15, 'data');
        $this->getJson($base.'&page=2')->assertJsonCount(2, 'data');
        $this->getJson($base.'&category=court')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $id);
        $this->getJson('/api/community/posts?city=unknown')->assertJsonPath('meta.total', 0);
        $this->getJson($base.'&q='.urlencode('100%'))->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $id);
        $this->getJson($base.'&q='.urlencode('测试球场'))->assertJsonPath('meta.total', 17);
    }

    public function test_only_author_can_delete_and_deleted_posts_hide_comments_images_and_interactions(): void
    {
        $id = $this->createPost(['images' => [UploadedFile::fake()->image('court.jpg')]]);
        $this->actingAs($this->other)->deleteJson("/api/community/posts/$id")->assertForbidden();
        $this->postJson("/api/community/posts/$id/comments", ['content' => '准备去看看'])->assertCreated();
        $this->postJson("/api/community/posts/$id/favorites", ['active' => true])->assertOk();
        $this->actingAs($this->owner)->deleteJson("/api/community/posts/$id")->assertOk();
        self::assertSame(0, PostModel::findOrFail($id)->is_on);
        foreach (["/api/community/posts/$id", "/api/community/posts/$id/comments", "/api/community/posts/$id/images/0"] as $url) {
            $this->getJson($url)->assertNotFound();
        }
        foreach (['likes', 'favorites', 'comments'] as $endpoint) {
            $this->postJson("/api/community/posts/$id/$endpoint", ['active' => true, 'content' => '不可写入'])->assertNotFound();
        }
        $this->actingAs($this->other)->getJson('/api/community/posts?scope=saved')->assertJsonPath('meta.total', 0);
    }

    public function test_untrusted_input_cannot_change_author_or_store_arbitrary_image_paths(): void
    {
        $id = $this->createPost(['user_id' => $this->other->id, 'is_on' => 0, 'images_json' => [['file' => '../../.env']]]);
        self::assertSame($this->owner->id, PostModel::findOrFail($id)->user_id);
        self::assertSame(1, PostModel::findOrFail($id)->is_on);
        self::assertSame([], PostModel::findOrFail($id)->images_json);
    }

    public function test_failed_post_creation_cleans_up_its_uploaded_photos(): void
    {
        PostModel::saving(function ($post) {
            if ($post->title === '触发回滚') {
                throw new \RuntimeException('intentional post failure');
            }
        });
        $this->actingAs($this->owner)->post('/api/community/posts', $this->payload(['title' => '触发回滚', 'images' => [UploadedFile::fake()->image('court.jpg')]]), ['Accept' => 'application/json'])->assertStatus(500);
        self::assertSame(0, PostModel::where('title', '触发回滚')->count());
        self::assertCount(0, Storage::disk('local')->allFiles());
    }
}
