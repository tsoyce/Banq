<?php

namespace App\Services\Crawl;

use RuntimeException;

/** A100 · Сайт запретил обход этого адреса в robots.txt — не ходим. */
class CrawlBlocked extends RuntimeException {}
