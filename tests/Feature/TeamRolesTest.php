<?php

namespace Tests\Feature;

use App\Admin\Navigation;
use App\Admin\ResourceRegistry;
use App\Models\Bank;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Review;
use App\Models\User;
use App\Support\Sso\SsoUsers;
use Database\Seeders\BankSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** A621 · Модератор ведёт отзывы и комментарии, тестер смотрит и ничего не меняет; обе роли приходят из TSOY ID. */
class TeamRolesTest extends TestCase
{
    use RefreshDatabase;

    private Post $post;

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        (new BankSeeder)->run();
        $this->post = Post::create(['title' => 'Статья', 'slug' => 'statya', 'body' => '<p>текст</p>', 'type' => 'post', 'kind' => 'article',
            'status' => 'published', 'published_at' => now()->subHour(), 'allow_comments' => true]);
    }

    private function person(string $role): User
    {
        return User::factory()->create(['role' => $role]);
    }

    private function review(): Review
    {
        $author = User::factory()->create(['email' => 'avtor@example.com']);

        return Review::create(['user_id' => $author->id, 'bank_id' => Bank::first()->id, 'score' => 4, 'title' => 'Хороший банк',
            'body' => str_repeat('текст ', 20), 'status' => 'pending', 'ip' => '203.0.113.7']);
    }

    private function items(User $u): array
    {
        return collect((new Navigation(app(ResourceRegistry::class)))->items($u))->pluck('key')->all();
    }

    public function test_moderator_has_reviews_and_comments_only(): void
    {
        $m = $this->person('moderator');
        $review = $this->review();
        $comment = Comment::create(['post_id' => $this->post->id, 'user_id' => $review->user_id, 'body' => 'спорное', 'status' => 'pending']);

        $this->assertSame(['comments', 'admin.reviews.index'], $this->items($m));
        $this->actingAs($m)->get('/admin')->assertRedirect(route('admin.reviews.index'));
        // адрес и IP автора отзыва — только редакции
        $this->get('/admin/reviews')->assertOk()->assertSee('Хороший банк')->assertDontSee('avtor@example.com')->assertDontSee('203.0.113.7')
            ->assertDontSee(route('admin.dashboard').'"', false);
        $this->put("/admin/reviews/{$review->id}", ['action' => 'approve'])->assertRedirect();
        $this->assertSame('approved', $review->fresh()->status);

        $this->get('/admin/comments')->assertOk();
        $this->post('/admin/comments/bulk', ['action' => 'approve', 'ids' => [$comment->id]])->assertRedirect();
        $this->assertSame('approved', $comment->fresh()->status);
        $this->delete(route('blog.comments.destroy', $comment))->assertRedirect();
        $this->assertNull($comment->fresh());

        foreach (['/admin/posts', '/admin/posts/create', '/admin/banks', '/admin/users', '/admin/settings', '/admin/exchange', '/admin/exchange/tokens', '/admin/database', '/admin/news'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post('/admin/banks/bulk', ['action' => 'delete', 'ids' => [Bank::first()->id]])->assertForbidden();
        $this->assertSame([], collect($this->getJson('/admin/search?q='.urlencode('Статья'))->assertOk()->json())->where('type', 'Публикации')->all());
    }

    public function test_tester_sees_but_never_changes(): void
    {
        $t = $this->person('tester');
        $review = $this->review();
        $bank = Bank::first();
        $this->post->update(['status' => 'draft']);

        $this->actingAs($t)->get('/admin')->assertOk()->assertSee('Вы смотрите админку как тестер')->assertDontSee('Написать публикацию');
        $this->get('/admin/banks')->assertOk();
        $this->get("/admin/banks/{$bank->id}/edit")->assertOk();
        $this->get('/admin/reviews')->assertOk()->assertDontSee('avtor@example.com')->assertDontSee('203.0.113.7');
        $this->get($this->post->url())->assertOk(); // черновик на сайте

        // то, что у администратора, и ключи с выгрузками
        foreach (['/admin/users', '/admin/settings', '/admin/database', '/admin/mail', '/admin/chat', '/admin/sso', '/admin/exchange/tokens', '/admin/exchange/export'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->assertNotContains('users', $this->items($t));
        $this->assertNotContains('admin.exchange.tokens', $this->items($t));

        // «Сохранить» возвращает на страницу с пояснением и ничего не меняет
        $this->from("/admin/banks/{$bank->id}/edit")->put("/admin/banks/{$bank->id}", ['name' => 'Чужое имя'])
            ->assertRedirect("/admin/banks/{$bank->id}/edit")->assertSessionHasErrors('bulk');
        $this->assertSame($bank->name, $bank->fresh()->name);
        $this->put("/admin/reviews/{$review->id}", ['action' => 'approve'])->assertRedirect();
        $this->assertSame('pending', $review->fresh()->status);
        $this->putJson("/admin/reviews/{$review->id}", ['action' => 'approve'])->assertForbidden();

        $comment = Comment::create(['post_id' => $this->post->id, 'user_id' => $review->user_id, 'body' => 'чужой', 'status' => 'approved']);
        $this->delete(route('blog.comments.destroy', $comment))->assertForbidden();
    }

    /** Каждый пишущий маршрут админки, и завтрашний тоже, тестеру закрыт; модератору открыты только его. */
    public function test_every_writing_route_is_closed_unless_listed(): void
    {
        $tester = $moderator = [];
        foreach (Route::getRoutes() as $r) {
            $name = (string) $r->getName();
            if (! str_starts_with($name, 'admin.') || ! array_diff($r->methods(), ['GET', 'HEAD'])) {
                continue;
            }
            \App\Support\StaffAccess::allows('tester', $name, false, null) && $tester[] = $name;
            \App\Support\StaffAccess::allows('moderator', $name, false, str_starts_with($name, 'admin.resource.') ? 'banks' : null) && $moderator[] = $name;
        }
        $this->assertSame(['admin.country'], $tester);
        $this->assertEqualsCanonicalizing(['admin.country', 'admin.reviews.bulk', 'admin.reviews.update', 'admin.reviews.destroy'], $moderator);
    }

    public function test_reader_has_no_admin_and_editor_works_as_before(): void
    {
        $this->actingAs($this->person('user'))->get('/admin')->assertForbidden();
        $this->review();
        $this->actingAs($this->person('editor'))->get('/admin/reviews')->assertOk()->assertSee('avtor@example.com')->assertSee('203.0.113.7');
        $this->get('/admin/posts/create')->assertOk();
        $this->assertContains('admin.exchange.tokens', $this->items(auth()->user()));
    }

    public function test_roles_from_tsoy_id(): void
    {
        $role = fn (array $roles, int $level) => SsoUsers::roleFromClaims(['roles' => $roles, 'access_level' => $level]);
        $this->assertSame('tester', $role(['tester'], 50));
        $this->assertSame('moderator', $role(['moderator'], 55));
        $this->assertSame('moderator', $role([], 55));
        // на ступени 50 стоят ещё аудитор и поддержка: по числу тестера не даём
        $this->assertSame('user', $role([], 50));
        $this->assertSame('user', $role(['support'], 50));
        $this->assertSame('editor', $role(['editor', 'tester'], 60));

        $u = $this->person('user');
        SsoUsers::applyRole($u, ['roles' => ['editor'], 'access_level' => 60]);
        SsoUsers::applyRole($u, ['roles' => ['tester'], 'access_level' => 50]);
        $this->assertSame('tester', $u->fresh()->role); // понизили — сразу

        $slugs = array_column(json_decode(file_get_contents(public_path('.well-known/sso-portal.json')), true)['roles'], 'slug');
        $this->assertEqualsCanonicalizing(array_keys(\App\Support\StaffAccess::ROLES), $slugs);
    }
}
