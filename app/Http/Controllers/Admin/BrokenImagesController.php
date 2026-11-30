<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Support\Blog\BrokenImages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * A253 · Админка → Сайт → «Недостающие картинки»: картинки в текстах, которые лежат на чужих сайтах,
 * и замена каждой своим файлом (загрузить вручную или скачать сервером). Меняется только адрес картинки.
 */
class BrokenImagesController extends Controller
{
    public function __construct(private BrokenImages $images) {}

    public function index(): View
    {
        return view('admin.broken-images.index', ['rows' => $this->images->list()]);
    }

    public function upload(Request $request, int $post): RedirectResponse
    {
        $post = $this->post($post);
        $data = $request->validate([
            'src' => ['required', 'string', 'max:2000'],
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,gif', 'max:40960'],
        ], [], ['file' => 'файл']);
        $file = $request->file('file');
        $r = $this->images->store((string) file_get_contents($file->getRealPath()), $file->getClientOriginalName());

        return $this->finish($post, $data['src'], $r);
    }

    public function fetch(Request $request, int $post): RedirectResponse
    {
        $post = $this->post($post);
        $data = $request->validate(['src' => ['required', 'url:http,https', 'max:2000']]);
        @set_time_limit(60);

        return $this->finish($post, $data['src'], $this->images->fetch($data['src']));
    }

    /** Публикация или страница (у Post глобальный фильтр по типу). */
    private function post(int $id): Post
    {
        return Post::withoutGlobalScopes()->whereIn('type', ['post', 'page'])->findOrFail($id);
    }

    private function finish(Post $post, string $src, array $r): RedirectResponse
    {
        if (! ($r['ok'] ?? false)) {
            return back()->withErrors(['file' => 'Не получилось: '.($r['reason'] ?? 'файл не подошёл')])->with('focus', md5($src));
        }
        $n = $this->images->replace($post, $src, $r['path']);

        return back()->with('status', $n ? 'Картинка заменена в «'.$post->title.'».' : 'Эта картинка в тексте уже другая — обновите страницу.');
    }
}
