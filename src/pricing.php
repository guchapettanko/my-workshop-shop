<?php
declare(strict_types=1);

function unitPrice(int $base, string $taxClass): int
{
    return intdiv($base * ($taxClass === '食品' ? 108 : 110), 100);
}

function shippingFee(int $subtotal): int
{
    return $subtotal >= 5000 ? 0 : 880;
}

// のし付きギフト包装は商品数にかかわらず1注文に1回。中身が食品でも税率10%（税抜300円）。
function giftWrapFee(bool $giftWrap): int
{
    return $giftWrap ? unitPrice(300, '雑貨') : 0;
}

// クール便は冷蔵の商品が1点でもあれば1注文に1回。通常の送料が無料でもかかる。税率10%（税抜300円）。
function chilledFee(array $rows): int
{
    foreach ($rows as $row) {
        if ((int) $row['chilled'] === 1) {
            return unitPrice(300, '雑貨');
        }
    }
    return 0;
}

const COUPON_SANUKI10 = 'SANUKI10';

function normalizeCoupon(string $code): string
{
    return strtoupper(trim($code));
}

// SANUKI10：お酒を除いた商品の税込合計の10%を値引き（1円未満切り捨て）。送料・包装料は値引きしない。
function couponDiscount(array $rows, string $coupon): int
{
    $coupon = normalizeCoupon($coupon);
    if ($coupon === '') {
        return 0;
    }
    if ($coupon !== COUPON_SANUKI10) {
        throw new DomainException('クーポンコードが正しくありません。');
    }
    $eligible = 0;
    foreach ($rows as $row) {
        if ($row['tax_class'] !== 'お酒') {
            $eligible += $row['unit'] * $row['quantity'];
        }
    }
    return intdiv($eligible, 10);
}

// カート・注文手続き・注文確定で共通の金額計算。送料無料の判定は値引き後の税込商品合計で行い、包装料・クール便料金は含めない。
function orderAmounts(array $rows, string $coupon, bool $giftWrap): array
{
    $subtotal = 0;
    foreach ($rows as $row) {
        $subtotal += $row['unit'] * $row['quantity'];
    }
    $discount = couponDiscount($rows, $coupon);
    $shipping = shippingFee($subtotal - $discount);
    $giftFee = giftWrapFee($giftWrap);
    $coldFee = chilledFee($rows);
    return [
        'subtotal' => $subtotal,
        'discount' => $discount,
        'shipping' => $shipping,
        'gift_fee' => $giftFee,
        'cold_fee' => $coldFee,
        'total' => $subtotal - $discount + $shipping + $giftFee + $coldFee,
    ];
}
