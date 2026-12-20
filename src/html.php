<?php
declare(strict_types=1);

// HTMLに出す文字列のエスケープ。セッションやヘッダーに触れないので、テストからも読み込める。
function h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
