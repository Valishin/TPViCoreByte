<?php

namespace Tests\Feature\Pos;

use App\Models\Order;
use App\Models\Table;

class SplitBillTest extends PosTestCase
{
    public function test_split_by_products_creates_new_order_and_each_part_gets_its_own_ticket(): void
    {
        $this->openCash();
        $table = Table::factory()->create();
        $order = $this->openTable($table);
        $beer = $this->addLine($order['id'], ['product_id' => $this->product('Caña', 250, $this->drinks)->id, 'quantity' => 4])->json('line_id');
        $tapa = $this->addLine($order['id'], ['product_id' => $this->product('Bravas', 550)->id])->json('line_id');

        $new = $this->asWaiter()->postJson("/api/orders/{$order['id']}/split", ['lines' => [$beer => 1, $tapa => 1]])
            ->assertCreated()->assertJsonPath('data.total', 800)->json('data');

        $this->assertSame(750, Order::find($order['id'])->total); // quedan 3 cañas
        $this->assertSame(1550, 750 + $new['total']);

        $this->checkout($new['id'], [['method' => 'tarjeta', 'amount' => 800]])->assertCreated();
        $this->assertSame('ocupada', $table->fresh()->status->value); // queda el resto en la mesa

        $this->checkout($order['id'], [['method' => 'efectivo', 'amount' => 750]])->assertCreated();
        $this->assertSame('libre', $table->fresh()->status->value);
    }

    /** Tres que pagan cada uno lo suyo, con un 10 % de descuento en toda la mesa. */
    public function test_each_customer_pays_own_products_with_the_order_percentage_discount(): void
    {
        $this->openCash();
        $order = $this->openTable(Table::factory()->create(), 3);
        $pizza = $this->addLine($order['id'], ['product_id' => $this->product('Pizza', 1000)->id, 'quantity' => 3])->json('line_id');
        $beer = $this->addLine($order['id'], ['product_id' => $this->product('Caña', 250, $this->drinks)->id, 'quantity' => 2])->json('line_id');
        $this->asWaiter()->postJson("/api/orders/{$order['id']}/discount", ['type' => 'porcentaje', 'value' => 1000, 'reason' => 'Promoción'])->assertOk();
        $this->assertSame(3150, Order::find($order['id'])->total); // 35,00 € − 10 %

        $ana = $this->asWaiter()->postJson("/api/orders/{$order['id']}/split", ['lines' => [$pizza => 1, $beer => 1]])->assertCreated()->json('data');
        $this->assertSame(1125, $ana['total']); // 12,50 € − 10 %
        $this->assertSame('porcentaje', $ana['discount_type']);
        $this->assertSame('Promoción', $ana['discount_reason']);
        $this->checkout($ana['id'], [['method' => 'tarjeta', 'amount' => 1125]])->assertCreated();

        $luis = $this->asWaiter()->postJson("/api/orders/{$order['id']}/split", ['lines' => [$pizza => 1]])->assertCreated()->json('data');
        $this->assertSame(900, $luis['total']);
        $this->checkout($luis['id'], [['method' => 'efectivo', 'amount' => 900, 'tendered' => 1000]])->assertCreated();

        $this->assertSame(1125, Order::find($order['id'])->total); // lo que queda: pizza + caña − 10 %
        $this->assertSame(3150, 1125 + 900 + 1125);
    }

    public function test_fixed_amount_order_discount_stays_with_the_rest(): void
    {
        $order = $this->openTable();
        $pizza = $this->addLine($order['id'], ['product_id' => $this->product('Pizza', 1000)->id, 'quantity' => 2])->json('line_id');
        $this->asWaiter()->postJson("/api/orders/{$order['id']}/discount", ['type' => 'importe', 'value' => 200])->assertOk();

        $part = $this->asWaiter()->postJson("/api/orders/{$order['id']}/split", ['lines' => [$pizza => 1]])->assertCreated()->json('data');

        $this->assertSame(1000, $part['total']);
        $this->assertSame(800, Order::find($order['id'])->total);
    }

    public function test_line_discount_details_reach_the_pos(): void
    {
        $order = $this->openTable();
        $pizza = $this->addLine($order['id'], ['product_id' => $this->product('Pizza', 1000)->id])->json('line_id');
        $this->asWaiter()->postJson("/api/order-lines/{$pizza}/discount", ['type' => 'porcentaje', 'value' => 1000, 'reason' => 'Cliente habitual'])->assertOk();

        $line = $this->asWaiter()->getJson("/api/orders/{$order['id']}")->json('data.lines.0');
        $this->assertSame(['porcentaje', 1000, 'Cliente habitual', 100], [$line['discount_type'], $line['discount_value'], $line['discount_reason'], $line['discount_amount']]);

        // Quitar el descuento de la línea: valor 0.
        $this->asWaiter()->postJson("/api/order-lines/{$pizza}/discount", ['type' => 'porcentaje', 'value' => 0])->assertOk();
        $this->assertSame(0, $this->asWaiter()->getJson("/api/orders/{$order['id']}")->json('data.lines.0.discount_amount'));
    }

    public function test_cannot_split_everything(): void
    {
        $order = $this->openTable();
        $beer = $this->addLine($order['id'], ['product_id' => $this->product('Caña', 250, $this->drinks)->id, 'quantity' => 2])->json('line_id');

        $this->asWaiter()->postJson("/api/orders/{$order['id']}/split", ['lines' => [$beer => 2]])->assertUnprocessable();
    }

    public function test_table_with_several_open_accounts_in_floor_plan(): void
    {
        $this->openCash();
        $table = Table::factory()->create();
        $order = $this->openTable($table);
        $beer = $this->addLine($order['id'], ['product_id' => $this->product('Caña', 250, $this->drinks)->id, 'quantity' => 3])->json('line_id');
        $this->addLine($order['id'], ['product_id' => $this->product('Bravas', 550)->id]);
        $new = $this->asWaiter()->postJson("/api/orders/{$order['id']}/split", ['lines' => [$beer => 2]])->json('data');

        $card = collect($this->asWaiter()->getJson('/api/rooms')->json('data'))->flatMap(fn ($r) => $r['tables'])->firstWhere('id', $table->id);
        $this->assertCount(2, $card['orders']);
        $this->assertSame(1300, $card['total']); // 2,50 + 5,50 + 2 × 2,50
        $this->assertSame([$order['id'], $new['id']], array_column($card['orders'], 'id'));
        $this->assertSame('1 Caña, 1 Bravas', $card['orders'][0]['summary']);
        $this->assertSame('2 Caña', $card['orders'][1]['summary']);

        // Al cobrar una cuenta la mesa sigue ocupada con la otra; libre al cobrar la última.
        $this->checkout($order['id'], [['method' => 'tarjeta', 'amount' => 800]])->assertCreated();
        $card = collect($this->asWaiter()->getJson('/api/rooms')->json('data'))->flatMap(fn ($r) => $r['tables'])->firstWhere('id', $table->id);
        $this->assertSame('ocupada', $card['status']);
        $this->assertCount(1, $card['orders']);

        $this->checkout($new['id'], [['method' => 'tarjeta', 'amount' => 500]])->assertCreated();
        $this->assertSame('libre', $table->fresh()->status->value);
    }
}
