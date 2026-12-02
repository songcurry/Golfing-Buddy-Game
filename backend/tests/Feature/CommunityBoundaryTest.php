<?php

namespace Tests\Feature;

use App\Model\UserModel;
use Tests\TestCase;

final class CommunityBoundaryTest extends TestCase
{
    public function test_guests_cannot_publish_comment_like_save_or_delete(): void
    {
        foreach (['/api/community/posts', '/api/community/posts/1/comments', '/api/community/posts/1/likes', '/api/community/posts/1/favorites'] as $path) {
            $this->postJson($path)->assertUnauthorized();
        }
        $this->deleteJson('/api/community/posts/1')->assertUnauthorized();
        $this->deleteJson('/api/community/posts/1/comments/1')->assertUnauthorized();
    }

    public function test_invalid_public_filters_are_rejected_without_database_access(): void
    {
        $this->getJson('/api/community/posts?category=bad&scope=bad&page=0')->assertUnprocessable()->assertJsonValidationErrors(['category', 'scope', 'page']);
        $this->getJson('/api/community/posts/not-a-number')->assertNotFound();
    }

    public function test_write_validation_happens_before_database_access(): void
    {
        $user = new UserModel;
        $user->id = 1;
        $this->actingAs($user);
        $this->postJson('/api/community/posts', ['category' => 'court', 'title' => '标题', 'content' => '正文'])->assertUnprocessable()->assertJsonValidationErrors(['city', 'court_name', 'address', 'latitude', 'longitude']);
        $this->postJson('/api/community/posts/1/likes', [])->assertUnprocessable()->assertJsonValidationErrors('active');
        $this->postJson('/api/community/posts/1/comments', ['content' => '   '])->assertUnprocessable()->assertJsonValidationErrors('content');
    }

    public function test_csrf_protects_community_writes(): void
    {
        $this->app['env'] = 'local';
        $this->postJson('/api/community/posts')->assertStatus(419);
    }
}
