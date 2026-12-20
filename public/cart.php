<?php
declare(strict_types=1);
require __DIR__ . '/../src/web.php';
require __DIR__ . '/../src/orders.php';
$_SESSION['cart'] ??= [];
$error = '';
$coupon = $_SESSION['coupon'] ?? '';
$couponInput = $coupon;
if (isPost()) {
    $id = integer(input($_POST, 'id')) ?? 0;
    $item = product($id);
    $action = input($_POST, 'action');
    $quantity = integer(input($_POST, 'quantity'), 0);
    if ($action === 'coupon') {
        // クーポンは1注文に1枚。適用し直すと前のコードと置き換わる。
        $couponInput = input($_POST, 'coupon');
        try {
            couponDiscount([], $couponInput);
            $_SESSION['coupon'] = normalizeCoupon($couponInput);
        } catch (DomainException $e) {
            $error = $e->getMessage();
        }
    } elseif ($action === 'coupon_clear') {
        unset($_SESSION['coupon']);
    } elseif ($action === 'remove') {
        unset($_SESSION['cart'][$id]);
    } elseif (
        !$item ||
        $quantity === null ||
        $quantity < 1 ||
        !in_array($action, ['add', 'set'], true)
    ) {
        $error = '商品と数量を確認してください。';
    } else {
        $new = $action === 'add' ? ($_SESSION['cart'][$id] ?? 0) + $quantity : $quantity;
        if ($new > MAX_QUANTITY_PER_PRODUCT) {
            $error = '同じ商品は1注文につき' . MAX_QUANTITY_PER_PRODUCT . '個までです。';
        } elseif ($new > $item['stock']) {
            $error = '在庫を超える数量は指定できません。';
        } else {
            $_SESSION['cart'][$id] = $new;
        }
    }
    if ($error === '') {
        unset($_SESSION['checkout']);
        redirect('/cart.php');
    }
}
$rows = cartRows($_SESSION['cart']);
pageStart('カート');
?>
<h1>カート</h1><?php if ($error): ?>
<p class="error" role="alert"><?= h($error) ?></p>
<?php endif; ?>
<?php if (!$rows): ?><p>カートは空です。</p>
<a href="/">商品を探す</a>
<?php else: $amounts = orderAmounts($rows, $coupon, false); foreach ($rows as $row):
    $unit = $row['unit']; ?>
<article class="cartrow">
    <div class="photo thumb <?= h($row['photo']) ?>"></div>
    <div>
        <a href="/product.php?id=<?= $row['id'] ?>"><?= h($row['name']) ?></a>
        <p><?= yen($unit) ?> / 点</p>
    </div>
    <form class="inline" method="post"><?= csrfField() ?>
        <input type="hidden" name="id" value="<?= $row['id'] ?>">
        <label>数量
            <input type="number" name="quantity" min="1" max="<?= min((int) $row['stock'], MAX_QUANTITY_PER_PRODUCT) ?>" value="<?= $row['quantity'] ?>" required>
        </label>
        <button name="action" value="set" class="secondary">更新</button>
        <button name="action" value="remove" class="link" formnovalidate>削除</button>
    </form>
</article>
<?php endforeach; ?>
<section class="summary">
    <p>商品合計 <b><?= yen($amounts['subtotal']) ?></b></p>
    <?php if ($coupon !== ''): ?>
    <p>クーポン（<?= h($coupon) ?>）値引き <b>−<?= yen($amounts['discount']) ?></b></p>
    <?php endif; ?>
    <p>送料 <b><?= yen($amounts['shipping']) ?></b></p>
    <?php if ($amounts['cold_fee'] > 0): ?>
    <p>クール便料金（冷蔵商品を含むため） <b><?= yen($amounts['cold_fee']) ?></b></p>
    <?php endif; ?>
    <?php if ($amounts['shipping'] > 0): // 送料無料は値引き後の商品合計が src/pricing.php の shippingFee() と同じ 5,000円以上 ?>
    <p class="notice">あと<?= yen(5000 - ($amounts['subtotal'] - $amounts['discount'])) ?>で送料無料</p>
    <?php endif; ?>
    <p>お支払い合計 <strong><?= yen($amounts['total']) ?></strong></p>
    <form class="inline" method="post"><?= csrfField() ?>
        <label>クーポンコード
            <input name="coupon" maxlength="16" value="<?= h($couponInput) ?>">
        </label>
        <button name="action" value="coupon" class="secondary">適用</button>
        <?php if ($coupon !== ''): ?>
        <button name="action" value="coupon_clear" class="link" formnovalidate>取り消し</button>
        <?php endif; ?>
    </form>
    <a class="button" href="/checkout.php">注文手続きへ</a>
</section>
<?php endif; pageEnd(); ?>
