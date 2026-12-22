<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\SafeSvg;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** A05 · Технические настройки сайта: название, логотип, фавикон, подвал, копирайт, годы жизни. */
class SettingsController extends Controller
{
    public function edit(Request $request, Settings $settings): View
    {
        $this->authorizeAdmin($request);

        return view('admin.settings.edit', ['s' => $settings->all(), 'years' => $settings->years()]);
    }

    public function update(Request $request, Settings $settings): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $data = $request->validate([
            'site_name' => ['required', 'string', 'max:80'],
            'site_tagline' => ['nullable', 'string', 'max:160'],
            'site_description' => ['nullable', 'string', 'max:300'],
            'founded_year' => ['required', 'integer', 'min:1990', 'max:'.(date('Y') + 1)],
            'copyright' => ['nullable', 'string', 'max:120'],
            'footer_slogan' => ['nullable', 'string', 'max:160'], // A186
            'footer_text' => ['nullable', 'string', 'max:1000'],
            'contact_email' => ['nullable', 'email', 'max:160'],
            'theme_default' => ['required', 'in:dark,light'],
            'default_country' => ['nullable', 'exists:countries,slug'], // A21
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp,svg', 'max:2048'],
            'favicon' => ['nullable', 'file', 'mimes:png,ico,svg', 'max:512'],
            'remove_logo' => ['nullable', 'boolean'],
            'remove_favicon' => ['nullable', 'boolean'],
            'blog_premoderation' => ['nullable', 'boolean'], // A37
            'beta_enabled' => ['nullable', 'boolean'], // A140
            'beta_label' => ['nullable', 'string', 'max:16'],
            'beta_text' => ['nullable', 'string', 'max:400'],
        ]);

        $values = [
            'site.name' => $data['site_name'],
            'site.tagline' => $data['site_tagline'] ?? null,
            'site.description' => $data['site_description'] ?? null,
            'site.founded_year' => (int) $data['founded_year'],
            'site.copyright' => $data['copyright'] ?? null,
            'site.footer_slogan' => $data['footer_slogan'] ?? null, // A186
            'site.footer_text' => $data['footer_text'] ?? null,
            'site.contact_email' => $data['contact_email'] ?? null,
            'theme.default' => $data['theme_default'],
            'blog.premoderation' => (bool) ($data['blog_premoderation'] ?? false), // A37
            'beta.enabled' => (bool) ($data['beta_enabled'] ?? false), // A140
            'beta.label' => trim((string) ($data['beta_label'] ?? '')) ?: 'beta',
            'beta.text' => trim((string) ($data['beta_text'] ?? '')) ?: Settings::defaults()['beta.text'],
        ];
        if (! empty($data['default_country'])) {
            $values['country.default'] = $data['default_country'];
        }

        foreach (['logo', 'favicon'] as $field) {
            if ($request->boolean("remove_{$field}")) {
                $values["site.{$field}"] = null;
            }
            if ($file = $request->file($field)) {
                if (strtolower($file->getClientOriginalExtension()) === 'svg' && ! SafeSvg::check((string) file_get_contents($file->getRealPath()))) { // A591
                    throw ValidationException::withMessages([$field => 'В SVG есть скрипт или внешние ссылки — такой файл не принимаем.']);
                }
                $values["site.{$field}"] = $this->store($request->file($field), $field);
            }
        }

        $settings->set($values);

        return back()->with('status', 'Настройки сохранены');
    }

    /** A590 · Название, логотип и страна по умолчанию — на весь сайт: меняет администратор, а не редактор. */
    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()?->role === 'admin', 403, 'Настройки сайта меняет только администратор.');
    }

    private function store(UploadedFile $file, string $prefix): string
    {
        $name = $prefix.'-'.Str::random(8).'.'.$file->getClientOriginalExtension();
        $file->move(public_path('uploads/branding'), $name);

        return '/uploads/branding/'.$name;
    }
}
