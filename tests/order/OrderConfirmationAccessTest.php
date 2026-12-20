<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/../part2/WorkshopOrderTestCase.php';
require_once __DIR__ . '/../../src/order-detail.php';

// 注文確認ページ（public/order.php）と同じ順に、取得 → 本人確認 → 配送メモの表示を確かめる。
final class OrderConfirmationAccessTest extends WorkshopOrderTestCase
{
    private const MEMBERS = [
        'A' => ['id' => 1, 'email' => 'member-a@example.test', 'name' => '会員A'],
        'B' => ['id' => 2, 'email' => 'member-b@example.test', 'name' => '会員B'],
        'C' => ['id' => 3, 'email' => 'member-c@example.test', 'name' => '会員C'],
        '4' => ['id' => 4, 'email' => 'member-4@example.test', 'name' => '会員4'],
    ];

    /** public/order.php と同じ流れ。見られないときは null。 */
    private function open(string $viewer, int $orderId): ?array
    {
        $member = self::MEMBERS[$viewer];
        $order = loadOrderDetail($member, $orderId);
        $confirmation = $order === null ? null : orderConfirmation($member['id'], $order);
        if ($confirmation === null) {
            return null;
        }
        return [
            'order' => $confirmation['order'],
            'note_html' => orderNoteHtml($confirmation['delivery_note'], $order),
        ];
    }

    private function orderAs(int $memberId, string $note): int
    {
        $cart = [1 => 1];
        $key = bin2hex(random_bytes(16));
        return createOrder($memberId, $cart, $key, cartSignature(cartRows($cart)), '架空のお届け先', '', $note);
    }

    public static function sampleAccess(): array
    {
        return [
            '会員Aは自分の見本注文1を開ける' => ['A', 1, true],
            '会員Aは自分の見本注文1001を開ける' => ['A', 1001, true],
            '会員Aは会員Bの見本注文2を開けない' => ['A', 2, false],
            '会員Aは会員Cの見本注文3を開けない' => ['A', 3, false],
            '会員Aは会員Bの見本注文1002を開けない' => ['A', 1002, false],
            '会員Bは自分の見本注文2を開ける' => ['B', 2, true],
            '会員Bは会員Aの見本注文1を開けない' => ['B', 1, false],
            '会員Cは会員Aの見本注文1001を開けない' => ['C', 1001, false],
            '見本会員でない会員は見本注文1を開けない' => ['4', 1, false],
        ];
    }

    #[DataProvider('sampleAccess')]
    public function testOnlyOwnerCanOpenSampleOrder(string $viewer, int $orderId, bool $visible): void
    {
        $page = $this->open($viewer, $orderId);
        if (!$visible) {
            self::assertNull($page, '他人の見本注文は「注文が見つかりません」になる');
            return;
        }
        self::assertNotNull($page);
        self::assertSame(self::MEMBERS[$viewer]['id'], $page['order']['member_id']);
    }

    public function testOnlyOwnerCanOpenNewOrder(): void
    {
        $byA = $this->orderAs(1, '');
        $by4 = $this->orderAs(4, '');

        self::assertNotNull($this->open('A', $byA));
        self::assertNotNull($this->open('4', $by4));
        self::assertNull($this->open('B', $byA), '見本会員でも他人の新しい注文は開けない');
        self::assertNull($this->open('A', $by4), '見本会員でない会員の注文も本人以外は開けない');
        self::assertNull($this->open('4', $byA));
    }

    public function testConfirmationRejectsOtherMembersOrder(): void
    {
        $order = ['member_id' => 2, 'subtotal' => 1080, 'shipping' => 880, 'gift_fee' => 0, 'note' => ''];
        self::assertNull(orderConfirmation(1, $order));
        self::assertNull(orderConfirmation(0, $order));
        self::assertNotNull(orderConfirmation(2, $order));
    }

    public static function sampleNotes(): array
    {
        return [
            '会員Bの注文2' => ['B', 2, '&lt;b&gt;不在時は宅配ボックスへ&lt;/b&gt;'],
            '会員Cの注文3' => ['C', 3, '受け取りは&lt;b&gt;午前中&lt;/b&gt;を希望します'],
            '会員Aの注文1001' => ['A', 1001, '&lt;b&gt;割れ物注意&lt;/b&gt;でお願いします'],
        ];
    }

    #[DataProvider('sampleNotes')]
    public function testSampleNoteTagsAreShownAsText(string $viewer, int $orderId, string $expected): void
    {
        self::assertSame($expected, $this->open($viewer, $orderId)['note_html']);
    }

    public function testNewOrderNoteIsShownExactlyAsEntered(): void
    {
        $note = '<b>テスト</b>&amp;<script>x</script>';
        $id = $this->orderAs(1, $note);

        $page = $this->open('A', $id);
        self::assertSame($note, $page['order']['note'], '保存したメモは入力どおり');
        self::assertSame(
            '&lt;b&gt;テスト&lt;/b&gt;&amp;amp;&lt;script&gt;x&lt;/script&gt;',
            $page['note_html'],
        );
    }

    public function testNewOrderNoteMatchingSampleIsStillText(): void
    {
        // 一時テーブルでは注文番号が1から振られ、見本注文と番号が重なる。
        $this->orderAs(1, '');
        $id = $this->orderAs(2, '<b>不在時は宅配ボックスへ</b>');
        self::assertSame(2, $id);

        self::assertSame('&lt;b&gt;不在時は宅配ボックスへ&lt;/b&gt;', $this->open('B', $id)['note_html']);
    }
}
