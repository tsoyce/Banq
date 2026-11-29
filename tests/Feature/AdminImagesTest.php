<?php

namespace Tests\Feature;

use App\Admin\ResourceRegistry;
use App\Models\Bank;
use App\Models\Card;
use App\Support\RemoteImage;
use Database\Seeders\BankSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** A244–A245 · Картинки админки: ссылка на чужой сайт скачивается к нам, картинка карты выводится вместо рисунка. */
class AdminImagesTest extends TestCase
{
    use RefreshDatabase;

    private const WEBP = "RIFF\x10\x00\x00\x00WEBPVP8 0000";

    protected function setUp(): void
    {
        parent::setUp();
        $this->markInstalled();
        (new BankSeeder)->run();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(public_path('uploads/cards'));
        parent::tearDown();
    }

    public function test_remote_image_detects_type_by_bytes(): void
    {
        $this->assertSame('webp', RemoteImage::ext('application/octet-stream', self::WEBP));
        $this->assertSame('png', RemoteImage::ext('', "\x89PNG\r\n"));
        $this->assertNull(RemoteImage::ext('text/html', '<html>'));
        $this->assertTrue(RemoteImage::isExternal('https://www.bcc.kz/a.webp', 'bank.tsoy.in'));
        $this->assertFalse(RemoteImage::isExternal('/uploads/cards/a.webp', 'bank.tsoy.in'));
    }

    public function test_card_image_link_is_downloaded_and_shown(): void
    {
        Http::fake(['www.bcc.kz/*' => Http::response(self::WEBP, 200, ['Content-Type' => 'application/octet-stream'])]);
        $bank = Bank::where('code', 'BCC')->firstOrFail();
        $card = Card::create(['bank_id' => $bank->id, 'kind' => 'debit', 'name' => 'Card Plus', 'slug' => 'bcc-card-plus', 'is_active' => true]);

        $r = app(ResourceRegistry::class)->get('cards');
        $data = $r->absorbUploads(Request::create('/admin/cards/'.$card->id, 'PUT'), ['image' => 'https://www.bcc.kz/static/img_e1aa.webp'], $card);
        $this->assertMatchesRegularExpression('~^/uploads/cards/img-e1aa-[a-z0-9]{6}\.webp$~', $data['image']);
        $this->assertFileExists(public_path($data['image']));

        $card->update(['image' => $data['image']]);
        $this->get(route('cards.show', $card))->assertOk()->assertSee('plastic-img', false)->assertSee($data['image'], false);
        $this->assertStringContainsString("url('".$data['image']."')", $card->swatch());
    }

    public function test_unreachable_link_stays_as_is(): void
    {
        Http::fake(['cdn.example.org/*' => Http::response('', 403)]);
        $data = app(ResourceRegistry::class)->get('cards')->absorbUploads(Request::create('/admin/cards', 'POST'), ['image' => 'https://cdn.example.org/x.png']);
        $this->assertSame('https://cdn.example.org/x.png', $data['image']);
    }

    /** A246 · Материал: подпись → ключ, свой — как есть; металл виден на странице карты. */
    public function test_card_material_reference_and_custom(): void
    {
        $bank = Bank::where('code', 'BCC')->firstOrFail();
        $card = Card::create(['bank_id' => $bank->id, 'kind' => 'debit', 'name' => 'Metal', 'slug' => 'bcc-metal', 'is_active' => true, 'material' => 'Титан']);
        $this->assertSame('titanium', $card->material);
        $this->assertSame('Титан', $card->materialLabel());
        $this->get(route('cards.show', $card))->assertOk()->assertSee('is-metal', false)->assertSee('Титан');

        $card->update(['material' => 'Карбон']);
        $this->assertSame('Карбон', $card->fresh()->material);
        $this->actingAs($this->admin())->get('/admin/cards/'.$card->id.'/edit')->assertOk()->assertSee('value="Карбон"', false)->assertSee('Палладий');
    }
}
