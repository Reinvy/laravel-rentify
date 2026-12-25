<?php

namespace Tests\Feature;

use App\Models\Transaction;
use App\Models\User;
use App\Rental\Price;
use App\Rental\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class RentalTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private string $today;

    private string $end;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfDay()->addHours(5));
        $this->today = now()->toDateString();
        $this->end = now()->addDays(2)->toDateString();
        $this->owner = User::factory()->create();
        $this->artisan('rentify:create', ['slug' => 'alpha', 'email' => $this->owner->email])->assertSuccessful();
        $this->actingAs($this->owner);
        foreach (['Gadget', 'Kamera', 'Elektronik', 'Kendaraan'] as $i => $category) {
            $this->post('/studio/1', ['action' => 'asset', 'code' => 'A'.$i, 'category' => $category, 'identifier' => 'PRIVATE-'.$i, 'daily' => 100000, 'deposit' => 300000, 'name' => 'Model '.$i, 'licence' => 'A', 'valid_until' => $i === 3 ? $this->end : null, 'km_limit' => 200, 'km_price' => 2000])->assertSessionHasNoErrors();
        }
    }

    private function offer(array $ids): string
    {
        return $this->followingRedirects()->post('/t/alpha/quote', ['units' => $ids, 'branch' => 1, 'start' => $this->today, 'end' => $this->end, 'method' => 'pickup'])->assertOk()->viewData('reference');
    }

    private function submit(string $ref)
    {
        return $this->post('/t/alpha/book/'.$ref, ['agree' => 'on', 'customer' => 'Budi', 'phone' => '081234567890']);
    }

    private function reserve(array $ids): string
    {
        $ref = $this->offer($ids);
        $this->submit($ref)->assertRedirect('/r/'.$ref);

        return $ref;
    }

    private function checks(int $id, int $code, int $km = 12000): array
    {
        return ['checks' => [$id => ['ok' => ['on', 'on', 'on'], 'condition' => 'baik', 'code' => 'A'.$code, 'km' => $km, 'energy' => 75]], 'agreed' => 'on'];
    }

    public function test_private_receipt_and_isolation(): void
    {
        Storage::fake('private');
        $this->get('/')->assertOk()->assertSee('Alpha');
        $this->get('/t/alpha')->assertOk()->assertSee('Model 3')->assertDontSee('PRIVATE-');
        $this->get('/studio')->assertOk();
        $ref = $this->reserve([1]);
        $this->get('/r/'.$ref)->assertOk();
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aWTcAAAAASUVORK5CYII=');
        $this->post('/r/'.$ref, ['action' => 'proof', 'proof' => UploadedFile::fake()->createWithContent('proof.png', $png)])->assertSessionHasNoErrors();
        $this->get('/studio/1/'.$ref.'/proof')->assertOk();
        $this->flushSession();
        $this->get('/r/'.$ref)->assertNotFound();
        $other = User::factory()->create();
        $this->artisan('rentify:create', ['slug' => 'beta', 'email' => $other->email])->assertSuccessful();
        $this->actingAs($other);
        $this->get('/studio/1')->assertForbidden();
        $this->get('/studio/1/'.$ref.'/proof')->assertForbidden();
        $this->get('/studio/2?order='.$ref)->assertNotFound();
        $this->post('/studio/1/'.$ref, ['action' => 'pay', 'payment_ref' => 'fake'])->assertForbidden();
        $this->post('/t/beta/quote', ['units' => [1], 'branch' => 2, 'start' => $this->today, 'end' => $this->end, 'method' => 'pickup'])->assertSessionHasErrors();
    }

    public function test_two_quotes_retry_and_expiration(): void
    {
        $first = $this->offer([1, 2]);
        $other = $this->offer([2, 3]);
        $this->submit($first)->assertSessionHasNoErrors();
        $this->submit($first)->assertRedirect('/r/'.$first);
        $this->submit($other)->assertSessionHasErrors();
        $this->assertDatabaseCount('rentals', 1);
        $this->assertDatabaseCount('rental_items', 2);
        $this->get('/t/alpha')->assertDontSee('Model 1')->assertSee('Model 2');
        $this->travel(16)->minutes();
        $this->post('/studio/1/'.$first, ['action' => 'pay', 'payment_ref' => 'late'])->assertSessionHasErrors();
        $this->get('/t/alpha')->assertSee('Model 1');
        $this->artisan('rentify:expire')->assertSuccessful();
        $this->assertDatabaseHas('rentals', ['status' => 'expired']);
    }

    public function test_vehicle_licence_mileage_and_deposit(): void
    {
        $this->post('/t/alpha/quote', ['branch' => 1, 'units' => [1, 4], 'start' => $this->today, 'end' => $this->end, 'method' => 'pickup'])->assertSessionHasErrors();
        $ref = $this->reserve([4]);
        $url = '/studio/1/'.$ref;
        $this->post($url, ['action' => 'pay', 'payment_ref' => 'cash1'])->assertSessionHasNoErrors();
        $this->post($url, ['action' => 'pay', 'payment_ref' => 'cash2'])->assertSessionHasErrors();
        $this->get('/studio/1?order='.$ref)->assertOk()->assertSee('SIM');
        $dispatch = ['action' => 'dispatch', 'licence_class' => 'A'] + $this->checks(1, 3);
        $this->post($url, $dispatch + ['licence_until' => $this->today])->assertSessionHasErrors('licence_until');
        $this->post($url, $dispatch + ['licence_until' => $this->end])->assertSessionHasNoErrors();
        $this->post($url, ['action' => 'return', 'item' => 1, 'passed' => 1] + $this->checks(1, 3, 11999))->assertSessionHasErrors();
        $this->post($url, ['action' => 'return', 'item' => 1, 'passed' => 1] + $this->checks(1, 3, 12470))->assertSessionHasNoErrors();
        $this->get('/studio/1?order='.$ref)->assertOk()->assertSee('140.000')->assertSee('160.000');
        $this->post($url, ['action' => 'settle', 'balance' => '-160000', 'agreed' => 1, 'payment_ref' => 'refund1'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('rentals', ['status' => 'closed']);
        $this->assertEquals(340000, DB::table('rental_events')->sum('amount'));
    }

    public function test_partial_return_and_quarantine(): void
    {
        $ref = $this->reserve([1, 2, 3]);
        $url = '/studio/1/'.$ref;
        $this->post($url, ['action' => 'pay', 'payment_ref' => 'cash1'])->assertSessionHasNoErrors();
        $checks = [];
        for ($i = 1; $i <= 3; $i++) {
            $checks += $this->checks($i, $i - 1)['checks'];
        }
        $this->post($url, ['action' => 'dispatch', 'checks' => $checks, 'agreed' => 1])->assertSessionHasNoErrors();
        $this->get('/studio/1?order='.$ref)->assertOk();
        $this->post($url, ['action' => 'return', 'item' => 2, 'checks' => $checks])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('assets', ['id' => 2, 'state' => 'service']);
        $this->post($url, ['action' => 'return', 'item' => 2, 'checks' => $checks])->assertSessionHasErrors();
        $this->assertDatabaseHas('rentals', ['status' => 'out']);
        foreach ([1, 3] as $id) {
            $this->post($url, ['action' => 'return', 'item' => $id, 'passed' => 1, 'checks' => $checks])->assertSessionHasNoErrors();
        }
        $this->assertDatabaseHas('rentals', ['status' => 'inspection']);
        $this->post($url, ['action' => 'charge', 'fee' => 75000, 'agreed' => 1, 'note' => 'Servis lensa'])->assertSessionHasNoErrors();
        $this->get('/studio/1?order='.$ref)->assertSee('825.000');
    }

    public function test_tax_uses_full_subtotal(): void
    {
        $this->assertSame(33300, Price::total(300000, 1110)['tax']);
    }

    public function test_extensions_revalidate_availability_payment_and_cash_report(): void
    {
        $ref = $this->reserve([1]);
        $url = '/studio/1/'.$ref;
        $this->post($url, ['action' => 'pay', 'payment_ref' => 'payment'])->assertSessionHasNoErrors();
        $day = now()->addDays(3)->toDateString();
        $input = ['action' => 'extend', 'date' => $day, 'agreed' => 1, 'payment_ref' => 'extra'];
        $this->post($url, $input + ['paid' => '999'])->assertSessionHasErrors();
        $this->post($url, $input + ['paid' => '100000'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('rentals', ['end' => $day]);
        $csv = $this->get('/studio/1/report?day='.$this->today)->assertOk()->streamedContent();
        $this->assertStringContainsString('600000', $csv);
        $this->assertStringNotContainsString('08123456789', $csv);
        $this->today = now()->addDays(4)->toDateString();
        $this->end = now()->addDays(6)->toDateString();
        $this->reserve([1]);
        $this->post($url, ['action' => 'shift', 'date' => $this->today, 'agreed' => 1])->assertSessionHasErrors();
        $this->assertDatabaseHas('rentals', ['reference' => $ref, 'end' => $day]);
    }

    public function test_scoped_staff_and_temporary_receipt_link(): void
    {
        $ref = $this->reserve([2]);
        $link = URL::temporarySignedRoute('rentals.restore', now()->addMinutes(5), ['reference' => $ref]);
        $this->flushSession();
        $this->get('/r/'.$ref)->assertNotFound();
        $this->get($link)->assertRedirect('/r/'.$ref);
        $this->get('/r/'.$ref)->assertOk();
        $this->travel(6)->minutes();
        $this->get($link)->assertForbidden();
        $staff = User::factory()->create();
        $this->actingAs($this->owner);
        $this->post('/studio/1', ['action' => 'branch', 'name' => 'Utara'])->assertSessionHasNoErrors();
        $this->post('/studio/1', ['action' => 'staff', 'role' => 'warehouse', 'email' => $staff->email])->assertSessionHasNoErrors();
        $this->actingAs($staff);
        $this->get('/studio/1')->assertOk();
        $this->get('/studio/2')->assertForbidden();
        $this->get('/studio/1/report?day='.$this->today)->assertForbidden();
        $this->post('/studio/1/'.$ref, ['action' => 'pay', 'payment_ref' => 'pay'])->assertForbidden();
        $this->get('/admin')->assertForbidden();
    }

    public function test_legacy_quote_is_stable_and_receipt_is_not_public(): void
    {
        Storage::fake('private');
        config(['rental.tax_bps' => 1100]);
        DB::table('categories')->insert(['name' => 'Lens', 'slug' => 'lens', 'icon' => 'lens']);
        DB::table('brands')->insert(['name' => 'Test', 'slug' => 'test', 'logo' => 'logo']);
        DB::table('stores')->insert(['name' => 'Pusat', 'slug' => 'pusat', 'thumbnail' => 'image', 'address' => 'Jalan', 'is_open' => 1]);
        DB::table('products')->insert(['name' => 'Model', 'slug' => 'model', 'thumbnail' => 'image', 'about' => 'Lens', 'price' => 10000000, 'brand_id' => 1, 'category_id' => 1]);
        $this->post('/booking/model/save', ['store_id' => 1, 'duration' => 3, 'delivery_method' => 'pickup', 'started_at' => $this->end])->assertSessionHasNoErrors();
        $key = $this->get('/checkout/model/payment')->assertOk()->assertSee('333.000')->viewData('key');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aWTcAAAAASUVORK5CYII=');
        $this->post('/checkout/finish', ['checkout_key' => $key, 'proof' => UploadedFile::fake()->createWithContent('file.png', $png), 'phone_number' => '08123456789', 'name' => 'Test'])->assertRedirect('/success-booking/1');
        $transaction = Transaction::firstOrFail();
        Storage::disk('private')->assertExists($transaction->proof);
        $this->get('/success-booking/1')->assertOk();
        $this->flushSession();
        $this->get('/success-booking/1')->assertNotFound();
        DB::table('products')->update(['price' => 50000000]);
        $this->post('/transactions/details', ['phone_number' => '08123456789', 'trx_id' => $transaction->trx_id])->assertOk()->assertSee('33.000')->assertSee('333.000');
    }

    public function test_kit_bills_once_and_blocks_each_component(): void
    {
        $this->post('/studio/1', ['action' => 'kit', 'components' => [1, 2], 'name' => 'Creative Duo', 'daily' => 150000])->assertSessionHasNoErrors();
        $this->get('/t/alpha')->assertSee('Creative Duo');
        $input = ['kit' => 1, 'branch' => 1, 'start' => $this->today, 'end' => $this->end, 'method' => 'pickup'];
        $this->post('/t/alpha/quote', $input + ['units' => [1]])->assertSessionHasErrors();
        $offer = $this->followingRedirects()->post('/t/alpha/quote', $input)->assertOk()->assertSee('Creative Duo');
        $this->assertSame(300000, $offer->viewData('quote')['subtotal']);
        $this->submit($offer->viewData('reference'))->assertSessionHasNoErrors();
        $this->get('/t/alpha')->assertDontSee('Creative Duo')->assertDontSee('Model 0')->assertDontSee('Model 1')->assertSee('Model 2');
    }

    public function test_manual_refund_and_quarantine(): void
    {
        $ref = $this->reserve([2]);
        $url = '/studio/1/'.$ref;
        $this->post($url, ['action' => 'pay', 'payment_ref' => 'payment'])->assertSessionHasNoErrors();
        $this->post('/studio/1', ['action' => 'service', 'asset' => 2, 'note' => 'Maintenance'])->assertSessionHasNoErrors();
        $this->post($url, ['action' => 'dispatch'] + $this->checks(1, 1))->assertSessionHasErrors();
        $this->post($url, ['action' => 'refund', 'note' => 'Maintenance', 'payment_ref' => 'refund'])->assertSessionHasNoErrors();
        $this->assertEquals(0, DB::table('rental_events')->sum('amount'));
        $this->get('/t/alpha')->assertDontSee('Model 1');
    }

    public function test_platform_invoice_is_separate_and_grace_does_not_block_refunds(): void
    {
        $url = '/studio/1/'.$this->reserve([1]);
        $this->post($url, ['action' => 'pay', 'payment_ref' => 'payment'])->assertSessionHasNoErrors();
        $this->artisan('rentify:invoice', ['slug' => 'alpha', 'plan' => 'pro', 'due' => $this->today, 'total' => 250000])->assertSuccessful();
        $invoice = DB::table('subscription_invoices')->first();
        $this->travel(8)->days();
        $this->assertTrue(Subscription::restricted(1));
        $this->post('/studio/1', ['action' => 'branch', 'name' => 'Utara'])->assertSessionHasErrors();
        $this->post($url, ['action' => 'refund', 'note' => 'Refund', 'payment_ref' => 'return'])->assertSessionHasNoErrors();
        $this->artisan('rentify:paid', ['number' => $invoice->number, 'reference' => 'subscription-1'])->assertSuccessful();
        $this->assertFalse(Subscription::restricted(1));
        $this->assertDatabaseHas('tenants',['plan' => 'pro']);
        $this->assertEquals(0,DB::table('rental_events')->sum('amount'));
    }
}
