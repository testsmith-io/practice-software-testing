<?php
// Copyright (c) 2024-2026 Testsmith. All rights reserved.
// See LICENSE for details.

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Download;
use App\Models\Invoice;
use App\Models\User;
use App\Services\InvoiceNumberGenerator;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response as ResponseAlias;
use Tests\TestCase;

uses(DatabaseMigrations::class);

const INVOICE_ROUTE = '/invoices';
const INVOICE_ROUTE_SLASH = '/invoices/';
const INVOICE_POSTCODE = '1011AB';


beforeEach(function () {
    $this->admin = User::factory()->create(['role' => 'admin']);
    $this->customer = User::factory()->create(['role' => 'user']);
    $this->invoice = Invoice::factory()->create(['user_id' => $this->customer->id]);

    // Mock the Storage facade
    Storage::fake('local');
});

test('admin user can retrieve all invoices', function () {
    Invoice::factory()->count(10)->create();

    // Make a GET request to the endpoint
    $response = $this->getJson(INVOICE_ROUTE, $this->headers($this->admin));

    // Assert the correct status and structure of response
    $response->assertStatus(ResponseAlias::HTTP_OK);
    $response->assertJsonStructure([
        'current_page',
        'data',
    ]);
});

test('regular user can retrieve only their invoices', function () {
    Invoice::factory()->count(5)->create(['user_id' => $this->customer->id]);
    Invoice::factory()->count(5)->create();

    // Make a GET request to the endpoint
    $response = $this->getJson(INVOICE_ROUTE, $this->headers($this->customer));

    // Assert the correct status and response structure
    $response->assertStatus(ResponseAlias::HTTP_OK);
    $response->assertJsonCount(6, 'data');
    // Assuming 'data' contains the invoices
});

test('unauthenticated user cannot retrieve invoices', function () {
    // Make a GET request to the endpoint without authentication
    $response = $this->getJson(INVOICE_ROUTE);

    // Assert the unauthorized status
    $response->assertStatus(ResponseAlias::HTTP_UNAUTHORIZED);
});

test('it creates new invoice successfully bnpl', function () {
    $paymentDetails = [
        'monthly_installments' => '6'
    ];
    createsNewInvoiceSuccessfully($this, 'buy-now-pay-later', $paymentDetails);
});

test('it creates new invoice successfully gift card', function () {
    $paymentDetails = [
        'gift_card_number' => '1234567890123456',
        'validation_code' => '1234'
    ];
    createsNewInvoiceSuccessfully($this, 'gift-card', $paymentDetails);
});

test('it does not process an order paid with an invalid gift card', function () {
    $user = User::factory()->create(['role' => 'user']);
    $cart = Cart::factory()->create();
    $product = $this->addProduct();
    CartItem::factory()->create([
        'cart_id' => $cart->id,
        'product_id' => $product->id,
        'quantity' => 1,
        'discount_percentage' => 10
    ]);

    // Valid, consistent billing address so the only failure is the gift card.
    $expected = app(\App\Services\Postcode\PostcodeService::class)->lookup('NL', INVOICE_POSTCODE);

    $response = $this->postJson(INVOICE_ROUTE, [
        'cart_id' => $cart->id,
        'payment_method' => 'gift-card',
        'payment_details' => [
            'gift_card_number' => 'not-a-real-card',
            'validation_code' => '1'
        ],
        'billing_street' => $expected->street,
        'billing_city' => $expected->city,
        'billing_country' => 'NL',
        'billing_state' => $expected->state,
        'billing_postal_code' => INVOICE_POSTCODE
    ], $this->headers($user));

    $response->assertStatus(ResponseAlias::HTTP_UNPROCESSABLE_ENTITY);
    $response->assertJsonStructure(['payment_details.gift_card_number']);

    // Payment must not have been processed.
    $this->assertDatabaseMissing('payment_gift_card_details', ['gift_card_number' => 'not-a-real-card']);
    $this->assertDatabaseMissing('invoices', ['user_id' => $user->id]);
});

test('it creates new invoice successfully credit card', function () {
    $paymentDetails = [
        'credit_card_number' => '1234-5678-9101-1121',
        'expiration_date' => '12/2030',
        'cvv' => '123',
        'card_holder_name' => 'John Doe'
    ];
    createsNewInvoiceSuccessfully($this, 'credit-card', $paymentDetails);
});

test('it creates new invoice successfully cash', function () {
    createsNewInvoiceSuccessfully($this, 'cash-on-delivery', []);
});

test('it creates new invoice successfully bank transfer', function () {
    $this->app['env'] = 'local';

    $paymentDetails = [
        'bank_name' => 'Test Bank',
        'account_name' => 'John Doe',
        'account_number' => '123456789'
    ];
    createsNewInvoiceSuccessfully($this, 'bank-transfer', $paymentDetails);
});

test('it rejects an invoice whose address does not match the selected country', function () {
    $user = User::factory()->create(['role' => 'user']);
    $cart = Cart::factory()->create();
    $product = $this->addProduct();
    CartItem::factory()->create([
        'cart_id' => $cart->id,
        'product_id' => $product->id,
        'quantity' => 1,
        'discount_percentage' => 10
    ]);

    // Albania selected, but Austrian (Vienna) address data entered.
    $requestData = [
        'cart_id' => $cart->id,
        'payment_method' => 'cash-on-delivery',
        'payment_details' => (object)[],
        'billing_street' => 'Stephansplatz',
        'billing_city' => 'Wien',
        'billing_country' => 'AL',
        'billing_state' => 'Wien',
        'billing_postal_code' => '1020'
    ];

    $response = $this->postJson(INVOICE_ROUTE, $requestData, $this->headers($user));

    // BaseFormRequest returns validation errors at the top level (not wrapped
    // in an "errors" key), so assert the key directly.
    $response->assertStatus(ResponseAlias::HTTP_UNPROCESSABLE_ENTITY);
    $response->assertJsonStructure(['billing_country']);
});

test('it rejects an invoice whose postcode format does not fit the country', function () {
    $user = User::factory()->create(['role' => 'user']);
    $cart = Cart::factory()->create();
    $product = $this->addProduct();
    CartItem::factory()->create([
        'cart_id' => $cart->id,
        'product_id' => $product->id,
        'quantity' => 1,
        'discount_percentage' => 10
    ]);

    // Austria selected, but a Dutch-format postcode entered.
    $requestData = [
        'cart_id' => $cart->id,
        'payment_method' => 'cash-on-delivery',
        'payment_details' => (object)[],
        'billing_street' => 'Stephansplatz',
        'billing_city' => 'Wien',
        'billing_country' => 'AT',
        'billing_state' => 'Wien',
        'billing_postal_code' => INVOICE_POSTCODE
    ];

    $response = $this->postJson(INVOICE_ROUTE, $requestData, $this->headers($user));

    $response->assertStatus(ResponseAlias::HTTP_UNPROCESSABLE_ENTITY);
    $response->assertJsonStructure(['billing_country']);
});

test('admin can retrieve any invoice', function () {
    $response = $this->getJson(INVOICE_ROUTE_SLASH . $this->invoice->id, $this->headers($this->admin));

    $response->assertStatus(200);
    $response->assertJson(['id' => $this->invoice->id]);
});

test('user can retrieve their own invoice', function () {
    $response = $this->getJson(INVOICE_ROUTE_SLASH . $this->invoice->id, $this->headers($this->customer));

    $response->assertStatus(200);
    $response->assertJson(['id' => $this->invoice->id]);
});

test('unauthenticated user cannot retrieve invoice', function () {
    $response = $this->getJson(INVOICE_ROUTE_SLASH . $this->invoice->id);

    $response->assertStatus(ResponseAlias::HTTP_UNAUTHORIZED);
});

test('returns not found for nonexistent invoice', function () {
    $response = $this->getJson('/invoices/99999', $this->headers($this->customer));

    $response->assertStatus(ResponseAlias::HTTP_NOT_FOUND);
});

test('it downloads the invoice pdf successfully', function () {
    $invoiceNumber = $this->invoice->invoice_number;

    // Create a fake file for testing
    Storage::disk('local')->put("invoices/{$invoiceNumber}.pdf", 'Dummy content');

    $response = $this->get("/invoices/{$invoiceNumber}/download-pdf", $this->headers($this->customer));

    $response->assertStatus(ResponseAlias::HTTP_OK);
    $response->assertHeader('Content-Disposition', 'attachment; filename=' . $invoiceNumber . '.pdf');
});

test('it returns not found if pdf does not exist', function () {
    $invoiceNumber = $this->invoice->invoice_number;

    $response = $this->get("/invoices/{$invoiceNumber}/download-pdf", $this->headers($this->customer));

    $response->assertStatus(ResponseAlias::HTTP_NOT_FOUND);
    $response->assertJson(['message' => 'Document not created. Try again later.']);
});

test('it retrieves status for existing invoice', function () {
    $invoiceNumber = $this->invoice->invoice_number;
    Download::create([
        'name' => $invoiceNumber,
        'status' => 'COMPLETED',
        'type' => 'INVOICE'
    ]);

    $response = $this->get("/invoices/{$invoiceNumber}/download-pdf-status", $this->headers($this->customer));

    $response->assertStatus(ResponseAlias::HTTP_OK);
    $response->assertJson(['status' => 'COMPLETED']);
});

test('it returns not initiated for invoice without generated pdf', function () {
    $invoiceNumber = $this->invoice->invoice_number;

    $response = $this->get("/invoices/{$invoiceNumber}/download-pdf-status", $this->headers($this->customer));

    $response->assertStatus(ResponseAlias::HTTP_BAD_REQUEST);
    $response->assertJson(['status' => 'NOT_INITIATED']);
});

test('it returns unauthorized if user is not authenticated', function () {
    $invoiceNumber = 'INV-12345';

    $response = $this->get("/invoices/{$invoiceNumber}/download-pdf");

    $response->assertStatus(ResponseAlias::HTTP_UNAUTHORIZED);
});

test('it cannot download another users invoice pdf', function () {
    $otherInvoice = Invoice::factory()->create();
    Storage::disk('local')->put("invoices/{$otherInvoice->invoice_number}.pdf", 'Dummy content');

    $response = $this->get("/invoices/{$otherInvoice->invoice_number}/download-pdf", $this->headers($this->customer));

    $response->assertStatus(ResponseAlias::HTTP_NOT_FOUND);
});

test('it cannot read another users invoice pdf status', function () {
    $otherInvoice = Invoice::factory()->create();
    Download::create([
        'name' => $otherInvoice->invoice_number,
        'status' => 'COMPLETED',
        'type' => 'INVOICE'
    ]);

    $response = $this->get("/invoices/{$otherInvoice->invoice_number}/download-pdf-status", $this->headers($this->customer));

    $response->assertStatus(ResponseAlias::HTTP_NOT_FOUND);
});

test('admin can download any users invoice pdf', function () {
    $otherInvoice = Invoice::factory()->create();
    Storage::disk('local')->put("invoices/{$otherInvoice->invoice_number}.pdf", 'Dummy content');

    $response = $this->get("/invoices/{$otherInvoice->invoice_number}/download-pdf", $this->headers($this->admin));

    $response->assertStatus(ResponseAlias::HTTP_OK);
});

test('it updates invoice status successfully', function () {
    $payload = [
        'status' => 'COMPLETED',
        'status_message' => 'Order completed successfully'
    ];

    $response = $this->putJson("/invoices/{$this->invoice->id}/status", $payload, $this->headers($this->customer));

    $response->assertStatus(ResponseAlias::HTTP_OK);
    $response->assertExactJson(['success' => true]);
    $this->assertDatabaseHas('invoices', [
        'id' => $this->invoice->id,
        'status' => 'COMPLETED',
        'status_message' => 'Order completed successfully'
    ]);
});

test('it returns validation error for invalid status', function () {
    $payload = [
        'status' => 'INVALID_STATUS',
        'status_message' => 'Invalid status update'
    ];

    $response = $this->putJson("/invoices/{$this->invoice->id}/status", $payload, $this->headers($this->customer));

    $response->assertStatus(ResponseAlias::HTTP_UNPROCESSABLE_ENTITY);
});

test('partial update invoice', function () {
    $payload = [
        'billing_street' => 'new street'
    ];

    $response = $this->patchJson("/invoices/{$this->invoice->id}", $payload, $this->headers($this->customer));

    $response->assertStatus(ResponseAlias::HTTP_OK)
        ->assertExactJson([
            'success' => true,
        ]);

    $this->assertDatabaseHas('invoices', [
        'id' => $this->invoice->id,
        'billing_street' => 'new street'
    ]);
});

test('it returns not found for nonexistent invoice', function () {
    $response = $this->putJson("/invoices/99999/status", ['status' => 'COMPLETED'], $this->headers($this->customer));

    $response->assertStatus(ResponseAlias::HTTP_NOT_FOUND);
});

test('regular user can search invoices', function () {
    $response = $this->get("/invoices/search?q={$this->invoice->invoice_number}", $this->headers($this->customer));
    $response->assertStatus(ResponseAlias::HTTP_OK);
});

test('admin user can search invoices', function () {
    $response = $this->get("/invoices/search?q={$this->invoice->invoice_number}", $this->headers($this->admin));
    $response->assertStatus(ResponseAlias::HTTP_OK);
});

/**
 * @param TestCase $test
 * @param string $paymentMethod
 * @param array $paymentDetails
 */
function createsNewInvoiceSuccessfully(TestCase $testCase, string $paymentMethod, array $paymentDetails): void
{
    $invoiceNumberGeneratorMock = Mockery::mock(InvoiceNumberGenerator::class);
    $invoiceNumberGeneratorMock->shouldReceive('generate')
        ->once()
        ->andReturn('INV-' . now()->year . '-12345678');

    app()->instance(InvoiceNumberGenerator::class, $invoiceNumberGeneratorMock);

    $user = User::factory()->create(['role' => 'user']);
    $cart = Cart::factory()->create();
    $product = $testCase->addProduct();
    CartItem::factory()->create([
        'cart_id' => $cart->id,
        'product_id' => $product->id,
        'quantity' => 1,
        'discount_percentage' => 10
    ]);

    // The city/state must be consistent with the selected country, so derive
    // them from the same postcode lookup the checkout uses (see
    // AddressMatchesCountry).
    $expected = app(\App\Services\Postcode\PostcodeService::class)->lookup('NL', INVOICE_POSTCODE);

    $requestData = [
        'cart_id' => $cart->id,
        'payment_method' => $paymentMethod,
        'payment_details' => empty($paymentDetails) ? (object)[] : $paymentDetails,
        'billing_street' => $expected->street,
        'billing_city' => $expected->city,
        'billing_country' => 'NL',
        'billing_state' => $expected->state,
        'billing_postal_code' => INVOICE_POSTCODE
    ];

    $response = $testCase->postJson(INVOICE_ROUTE, $requestData, $testCase->headers($user));

    $response->assertStatus(ResponseAlias::HTTP_CREATED);
}
