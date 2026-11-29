<?php

namespace App\Services\Crawl;

/** A100 · Ответ вежливого загрузчика. notModified — сервер ответил 304 на условный запрос (ETag / Last-Modified). */
final class FetchResult
{
    public function __construct(
        public readonly int $status,
        public readonly string $body,
        public readonly string $url,
        public readonly ?string $contentType = null,
        public readonly ?string $etag = null,
        public readonly ?string $lastModified = null,
    ) {}

    public function notModified(): bool
    {
        return $this->status === 304;
    }
}
