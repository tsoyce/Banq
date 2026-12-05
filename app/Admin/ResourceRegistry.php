<?php

namespace App\Admin;

use App\Admin\Resources\AdCampaignResource;
use App\Admin\Resources\AdCreativeResource;
use App\Admin\Resources\AdSlotResource;
use App\Admin\Resources\BankResource;
use App\Admin\Resources\CardResource;
use App\Admin\Resources\CardTierResource;
use App\Admin\Resources\CodeSnippetResource;
use App\Admin\Resources\CommentResource;
use App\Admin\Resources\CountryResource;
use App\Admin\Resources\DepositProductResource;
use App\Admin\Resources\DepositRateResource;
use App\Admin\Resources\HarvestSourceResource;
use App\Admin\Resources\LoanResource;
use App\Admin\Resources\NewsItemResource;
use App\Admin\Resources\NewsSourceResource;
use App\Admin\Resources\PageResource;
use App\Admin\Resources\PaymentSystemResource;
use App\Admin\Resources\PerkResource;
use App\Admin\Resources\PostCategoryResource;
use App\Admin\Resources\PostResource;
use App\Admin\Resources\PostSectionResource;
use App\Admin\Resources\RedirectResource;
use App\Admin\Resources\ServicePackageResource;
use App\Admin\Resources\UserResource;

/** A24 · Ресурсы админки по ключу URL. Порядок — порядок в меню. */
class ResourceRegistry
{
    /** @var array<string, resource> */
    private array $resources = [];

    public function __construct()
    {
        // A32 · карты, пакеты, платёжные системы и уровни
        foreach ([new CountryResource, new BankResource, new DepositProductResource, new DepositRateResource,
            new CardResource, new ServicePackageResource, new PaymentSystemResource, new CardTierResource, new LoanResource, new PerkResource, new UserResource, // A83 · кредиты; A288 · плюшки
            new PostResource, new PostSectionResource, new PostCategoryResource, new CommentResource, // A37 · блог; A136 · разделы журнала
            new PageResource, new RedirectResource, // A42 · страницы и редиректы
            new AdCampaignResource, new AdCreativeResource, new AdSlotResource, new CodeSnippetResource, // A51 реклама, A50 коды
            new NewsItemResource, new NewsSourceResource, new HarvestSourceResource] as $r) { // A101 новости рынка, A104 источники данных
            $this->resources[$r->key()] = $r;
        }
    }

    /** @return array<string, resource> */
    public function all(): array
    {
        return $this->resources;
    }

    public function get(string $key): Resource
    {
        return $this->resources[$key] ?? abort(404);
    }

    public function keys(): array
    {
        return array_keys($this->resources);
    }
}
