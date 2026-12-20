<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/../../part2/WorkshopOrderTestCase.php';

// docs/shop-rules.md「数量と在庫」：1注文につき同じ商品は10個まで。別の商品にはそれぞれの上限を適用する。
// 在庫は注文確定時に減らす。在庫不足なら注文を受け付けず、在庫も変えない。
// 使う商品（初期在庫）：1 乾麺(50)、2 半生(30)、5 醤油(40)。どれも冷蔵ではない。
final class QuantityAndStockTest extends WorkshopOrderTestCase
{
    public static function acceptedCarts(): array
    {
        return [
            'Q1 同じ商品10個' => [[1 => 10]],
            'Q2 別の商品をそれぞれ10個' => [[1 => 10, 5 => 10]],
            'Q3 乾麺10個と半生10個' => [[1 => 10, 2 => 10]],
        ];
    }

    #[DataProvider('acceptedCarts')]
    public function testOrderUpToTenOfEachProductIsAccepted(array $cart): void
    {
        $before = $this->stocks($cart);

        $this->placeOrder($cart);

        foreach ($cart as $id => $quantity) {
            self::assertSame($before[$id] - $quantity, $this->stock($id), "商品{$id}の在庫は注文数だけ減る");
        }
        self::assertSame(1, $this->orderCount());
    }

    public static function rejectedCarts(): array
    {
        return [
            'Q4 同じ商品11個' => [[1 => 11]],
            'Q5 10個と11個' => [[1 => 10, 5 => 11]],
        ];
    }

    #[DataProvider('rejectedCarts')]
    public function testOrderOverTenOfOneProductIsRejectedWithoutChangingStock(array $cart): void
    {
        // 在庫は足りているので、断る理由は数量の上限だけ。
        $this->assertOrderRejectedWithoutChanges($cart);
    }

    public function testOrderOfExactlyTheRemainingStockIsAccepted(): void
    {
        $this->setStock(1, 5);

        $this->placeOrder([1 => 5]);

        self::assertSame(0, $this->stock(1));
        self::assertSame(1, $this->orderCount());
    }

    public function testOrderOverStockIsRejectedWithoutChangingStock(): void
    {
        $this->setStock(1, 5);

        $this->assertOrderRejectedWithoutChanges([1 => 6]);
    }

    public function testShortageOfOneProductRejectsTheWholeOrder(): void
    {
        $this->setStock(5, 2);

        // 乾麺は足りていても、醤油が足りなければ注文全体を受け付けず、乾麺の在庫も減らさない。
        $this->assertOrderRejectedWithoutChanges([1 => 3, 5 => 3]);
    }

    private function assertOrderRejectedWithoutChanges(array $cart): void
    {
        $before = $this->stocks($cart);
        try {
            $this->placeOrder($cart);
            self::fail('注文を受け付けてはいけない');
        } catch (DomainException) {
        }
        self::assertSame($before, $this->stocks($cart), '在庫は変わらない');
        self::assertSame(0, $this->orderCount(), '注文は記録されない');
        self::assertSame([], glob($this->receipts . '/*'), '注文控えは残らない');
    }

    private function setStock(int $id, int $stock): void
    {
        query('UPDATE products SET stock=? WHERE id=?', [$stock, $id]);
    }

    private function stock(int $id): int
    {
        return (int) query('SELECT stock FROM products WHERE id=?', [$id])->fetchColumn();
    }

    private function stocks(array $cart): array
    {
        $stocks = [];
        foreach (array_keys($cart) as $id) {
            $stocks[$id] = $this->stock($id);
        }
        return $stocks;
    }

    private function orderCount(): int
    {
        return (int) query('SELECT COUNT(*) FROM orders')->fetchColumn();
    }
}
