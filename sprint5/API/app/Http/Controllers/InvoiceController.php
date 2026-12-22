<?php
// Copyright (c) 2024-2026 Testsmith. All rights reserved.
// See LICENSE for details.

namespace App\Http\Controllers;

use App\Http\Requests\Invoice\PatchInvoice;
use App\Http\Requests\Invoice\StoreInvoice;
use App\Jobs\SendCheckoutEmail;
use App\Rules\AddressMatchesCountry;
use App\Models\PaymentzCreditCardDetails;
use App\Services\InvoiceService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response as ResponseAlias;

class InvoiceController extends Controller
{

    private $invoiceService;

    public function __construct(InvoiceService $invoiceService)
    {
        $this->invoiceService = $invoiceService;
        $this->middleware('auth:users')->except(['storeGuest']);
    }

    /**
     * @OA\Get(
     *      path="/invoices",
     *      operationId="getInvoices",
     *      tags={"Invoice"},
     *      summary="Retrieve all invoices",
     *      description="`admin` retrieves all invoices, `user` retrieves only related invoices",
     *      @OA\Parameter(
     *          name="page",
     *          in="query",
     *          description="pagenumber",
     *          required=false,
     *          @OA\Schema(type="integer")
     *      ),
     *      @OA\Response(
     *          response=200,
     *          description="Successful operation",
     *          @OA\JsonContent(
     *              title="PaginatedInvoiceResponse",
     *              @OA\Property(property="current_page", type="integer", example=1),
     *              @OA\Property(
     *                  property="data",
     *                  type="array",
     *                  @OA\Items(ref="#/components/schemas/InvoiceResponse")
     *              ),
     *              @OA\Property(property="from", type="integer", example=1),
     *              @OA\Property(property="last_page", type="integer", example=1),
     *              @OA\Property(property="per_page", type="integer", example=1),
     *              @OA\Property(property="to", type="integer", example=1),
     *              @OA\Property(property="total", type="integer", example=1),
     *          )
     *      ),
     *      @OA\Response(response="401", ref="#/components/responses/UnauthorizedResponse"),
     *      @OA\Response(response="404", ref="#/components/responses/ItemNotFoundResponse"),
     *      @OA\Response(response="405", ref="#/components/responses/MethodNotAllowedResponse"),
     *      security={{ "apiAuth": {} }}
     * )
     */
    public function index()
    {
        $isAdmin = app('auth')->parseToken()->getPayload()->get('role') == "admin";
        return $this->preferredFormat($this->invoiceService->getInvoices($isAdmin));
    }

    /**
     * @OA\Post(
     *      path="/invoices",
     *      operationId="storeInvoice",
     *      tags={"Invoice"},
     *      summary="Store new invoice",
     *      description="Store new invoice",
     *      @OA\RequestBody(
     *           required=true,
     *           description="Invoice request object",
     *           @OA\JsonContent(ref="#/components/schemas/InvoiceRequest")
     *       ),
     *      @OA\Response(
     *          response=200,
     *          description="Successful operation",
     *          @OA\JsonContent(ref="#/components/schemas/InvoiceResponse")
     *      ),
     *      @OA\Response(response="401", ref="#/components/responses/UnauthorizedResponse"),
     *      @OA\Response(response="404", ref="#/components/responses/ItemNotFoundResponse"),
     *      @OA\Response(response="405", ref="#/components/responses/MethodNotAllowedResponse"),
     *      @OA\Response(response="422", ref="#/components/responses/UnprocessableEntityResponse"),
     *      security={{ "apiAuth": {} }}
     * )
     */
    public function store(StoreInvoice $request)
    {
        $invoice = $this->invoiceService->createInvoice($request->except(['cart_id']), $request->input('cart_id'));
        $this->invoiceService->handlePayment($invoice->id, $request->input('payment_method'), Arr::except($request->input('payment_details'), ['@type']) ?? []);

        // Queue the checkout email so the user gets a fast response.
        SendCheckoutEmail::dispatch($invoice->id, Auth::user());

        return $this->preferredFormat($invoice, ResponseAlias::HTTP_CREATED);
    }

    /**
     * @OA\Post(
     *      path="/invoices/guest",
     *      operationId="storeGuestInvoice",
     *      tags={"Invoice"},
     *      summary="Store new guest invoice",
     *      description="Store new invoice for guest checkout",
     *      @OA\RequestBody(
     *           required=true,
     *           description="Guest invoice request object",
     *           @OA\JsonContent(
     *               allOf={
     *                   @OA\Schema(ref="#/components/schemas/InvoiceRequest"),
     *                   @OA\Schema(
     *                       @OA\Property(property="guest_email", type="string", format="email", description="Guest email address"),
     *                       @OA\Property(property="guest_first_name", type="string", description="Guest first name"),
     *                       @OA\Property(property="guest_last_name", type="string", description="Guest last name")
     *                   )
     *               }
     *           )
     *       ),
     *      @OA\Response(
     *          response=200,
     *          description="Successful operation",
     *          @OA\JsonContent(ref="#/components/schemas/InvoiceResponse")
     *      ),
     *      @OA\Response(response="422", ref="#/components/responses/UnprocessableEntityResponse")
     * )
     */
    public function storeGuest(Request $request)
    {
        $request->validate([
            'payment_method' => ['required', Rule::in(['bank-transfer', 'cash-on-delivery', 'credit-card', 'buy-now-pay-later', 'gift-card'])],
            "payment_details" => ['present'],
            'invoice_date' => 'date_format:Y-m-d',
            'billing_street' => ['required', 'string', 'max:70'],
            'billing_city' => ['required', 'string', 'max:40'],
            'billing_state' => ['string', 'max:40'],
            'billing_country' => ['required', 'string', 'max:40', new AddressMatchesCountry()],
            'billing_postal_code' => ['string', 'max:10'],
            'cart_id' => 'required',
            'guest_email' => ['required', 'email', 'max:255'],
            'guest_first_name' => ['required', 'string', 'max:255'],
            'guest_last_name' => ['required', 'string', 'max:255']
        ]);

        $invoice = $this->invoiceService->createGuestInvoice($request->except(['cart_id']), $request->input('cart_id'));
        $this->invoiceService->handlePayment($invoice->id, $request->input('payment_method'), Arr::except($request->input('payment_details'), ['@type']) ?? []);

        // Queue the checkout email for the guest so the response stays fast.
        $guestUser = (object) [
            'email' => $request->input('guest_email'),
            'first_name' => $request->input('guest_first_name'),
            'last_name' => $request->input('guest_last_name'),
        ];
        SendCheckoutEmail::dispatch($invoice->id, $guestUser);

        return $this->preferredFormat($invoice, ResponseAlias::HTTP_CREATED);
    }

    /**
     * @OA\Get(
     *      path="/invoices/{invoiceId}",
     *      operationId="getInvoice",
     *      tags={"Invoice"},
     *      summary="Retrieve specific invoice",
     *      description="Retrieve specific invoice",
     *      @OA\Parameter(
     *          name="invoiceId",
     *          in="path",
     *          example=1,
     *          description="The invoiceId parameter in path",
     *          required=true,
     *          @OA\Schema(type="string")
     *      ),
     *      @OA\Response(
     *          response=200,
     *          description="Successful operation",
     *          @OA\JsonContent(ref="#/components/schemas/InvoiceResponse")
     *      ),
     *      @OA\Response(response="401", ref="#/components/responses/UnauthorizedResponse"),
     *      @OA\Response(response="404", ref="#/components/responses/ItemNotFoundResponse"),
     *      @OA\Response(response="405", ref="#/components/responses/MethodNotAllowedResponse"),
     *      security={{ "apiAuth": {} }}
     * )
     */
    public function show($id)
    {
        $isAdmin = app('auth')->parseToken()->getPayload()->get('role') == "admin";
        return $this->preferredFormat($this->invoiceService->getInvoice($id, $isAdmin));
    }

    /**
     * @OA\Get(
     *      path="/invoices/{invoice_number}/download-pdf",
     *      operationId="downloadPDF",
     *      tags={"Invoice"},
     *      summary="Download already generated PDF of a specific invoice",
     *      description="Download already generated PDF of a specific invoice",
     *      @OA\Parameter(
     *          name="invoice_number",
     *          in="path",
     *          example=1,
     *          description="The invoice_number parameter in path",
     *          required=true,
     *          @OA\Schema(type="string")
     *      ),
     *      @OA\Response(
     *          response=200,
     *          description="Successful operation",
     *          @OA\JsonContent(ref="#/components/schemas/InvoiceResponse")
     *      ),
     *      @OA\Response(response="401", ref="#/components/responses/UnauthorizedResponse"),
     *      @OA\Response(response="404", ref="#/components/responses/ItemNotFoundResponse"),
     *      @OA\Response(response="405", ref="#/components/responses/MethodNotAllowedResponse"),
     *      security={{ "apiAuth": {} }}
     * )
     */
    public function downloadPDF($invoiceNumber)
    {
        $isAdmin = app('auth')->parseToken()->getPayload()->get('role') == "admin";
        $file = $this->invoiceService->downloadPDF($invoiceNumber, $isAdmin);
        if ($file) {
            return $file;
        }
        return $this->preferredFormat(['message' => 'Document not created. Try again later.'], ResponseAlias::HTTP_NOT_FOUND);
    }

    /**
     * @OA\Get(
     *      path="/invoices/{invoice_number}/download-pdf-status",
     *      operationId="downloadPDFStatus",
     *      tags={"Invoice"},
     *      summary="Retrieve the status of the PDF.",
     *      description="Retrieve the status of the PDF. The status can be INITIATED, IN_PROGRESS, COMPLETED",
     *      @OA\Parameter(
     *          name="invoice_number",
     *          in="path",
     *          example=1,
     *          description="The invoice_number parameter in path",
     *          required=true,
     *          @OA\Schema(type="string")
     *      ),
     *      @OA\Response(
     *          response=200,
     *          description="Successful operation",
     *          @OA\JsonContent(ref="#/components/schemas/InvoiceResponse")
     *      ),
     *      @OA\Response(response="401", ref="#/components/responses/UnauthorizedResponse"),
     *      @OA\Response(response="404", ref="#/components/responses/ItemNotFoundResponse"),
     *      @OA\Response(response="405", ref="#/components/responses/MethodNotAllowedResponse"),
     *      security={{ "apiAuth": {} }}
     * )
     */
    public function downloadPDFStatus($invoiceNumber)
    {
        $isAdmin = app('auth')->parseToken()->getPayload()->get('role') == "admin";
        $status = $this->invoiceService->getPDFStatus($invoiceNumber, $isAdmin);

        if ($status['status'] === 'NOT_INITIATED') {
            return $this->preferredFormat($status, ResponseAlias::HTTP_BAD_REQUEST);
        }

        return $this->preferredFormat($status, ResponseAlias::HTTP_OK);
    }

    /**
     * @OA\Put(
     *      path="/invoices/{invoiceId}/status",
     *      operationId="updateInvoiceStatus",
     *      tags={"Invoice"},
     *      summary="Update invoice status",
     *      description="Update invoice status",
     *      @OA\Parameter(
     *          name="invoiceId",
     *          in="path",
     *          description="The invoiceId parameter in path",
     *          required=true,
     *          @OA\Schema(type="string")
     *      ),
     *      @OA\RequestBody(
     *          @OA\MediaType(
     *                  mediaType="application/json",
     *             @OA\Schema(
     *                 title="InvoiceStatusRequest",
     *                 @OA\Property(
     *                    property="status",
     *                    type="string",
     *                    enum={"AWAITING_FULFILLMENT", "ON_HOLD", "AWAITING_SHIPMENT", "SHIPPED", "COMPLETED"},
     *                    description="The status of the order"
     *                 ),
     *                 @OA\Property(
     *                    property="status_message",
     *                    type="string",
     *                    description="A message describing the status",
     *                    nullable=true,
     *                    minLength=5,
     *                    maxLength=50
     *                 ),
     *               )
     *           )
     *       ),
     *       @OA\Response(response="200", ref="#/components/responses/UpdateResponse"),
     *       @OA\Response(response="401", ref="#/components/responses/UnauthorizedResponse"),
     *       @OA\Response(response="404", ref="#/components/responses/ItemNotFoundResponse"),
     *       @OA\Response(response="405", ref="#/components/responses/MethodNotAllowedResponse"),
     *       @OA\Response(response="422", ref="#/components/responses/UnprocessableEntityResponse"),
     *       security={{ "apiAuth": {} }}
     * )
     */
    public function updateStatus($id, Request $request)
    {
        $request->validate([
            'status' => Rule::in("AWAITING_FULFILLMENT", "ON_HOLD", "AWAITING_SHIPMENT", "SHIPPED", "COMPLETED"),
            'status_message' => ['string', 'between:5,50', 'nullable'],
        ]);

        $updated = $this->invoiceService->updateInvoiceStatus($id, $request->all());

        return $updated
            ? $this->preferredFormat(['success' => true], ResponseAlias::HTTP_OK)
            : $this->preferredFormat(['message' => 'Invoice not found'], ResponseAlias::HTTP_NOT_FOUND);
    }

    /**
     * @OA\Get(
     *      path="/invoices/search",
     *      operationId="searchInvoice",
     *      tags={"Invoice"},
     *      summary="Retrieve specific invoices matching the search query",
     *      description="Search is performed on the `invoice_number`, `billing_street` and `status` column",
     *      @OA\Parameter(
     *          name="q",
     *          in="query",
     *          description="A query phrase",
     *          required=true,
     *          @OA\Schema(type="string")
     *      ),
     *      @OA\Parameter(
     *          name="page",
     *          in="query",
     *          description="pagenumber",
     *          required=false,
     *          @OA\Schema(type="integer")
     *      ),
     *      @OA\Response(
     *          response=200,
     *          description="Successful operation",
     *          @OA\JsonContent(
     *              title="PaginatedInvoiceResponse",
     *              @OA\Property(property="current_page", type="integer", example=1),
     *              @OA\Property(
     *                  property="data",
     *                  type="array",
     *                  @OA\Items(ref="#/components/schemas/InvoiceResponse")
     *              ),
     *              @OA\Property(property="from", type="integer", example=1),
     *              @OA\Property(property="last_page", type="integer", example=1),
     *              @OA\Property(property="per_page", type="integer", example=1),
     *              @OA\Property(property="to", type="integer", example=1),
     *              @OA\Property(property="total", type="integer", example=1),
     *          )
     *      ),
     *      @OA\Response(response="401", ref="#/components/responses/UnauthorizedResponse"),
     *      @OA\Response(response="404", ref="#/components/responses/ItemNotFoundResponse"),
     *      @OA\Response(response="405", ref="#/components/responses/MethodNotAllowedResponse"),
     *      security={{ "apiAuth": {} }}
     * )
     *
     * @OA\Query(
     *      path="/invoices/search",
     *      operationId="querySearchInvoice",
     *      tags={"Invoice"},
     *      summary="Retrieve specific invoices matching the search query (HTTP QUERY)",
     *      description="HTTP QUERY variant (RFC 10008) of `GET /invoices/search`: the search criteria are sent as a JSON request body.",
     *      @OA\RequestBody(
     *          required=true,
     *          description="Search criteria; same keys as the GET query parameters",
     *          @OA\JsonContent(
     *              required={"q"},
     *              @OA\Property(property="q", type="string", description="A query phrase", example="INV-2026"),
     *              @OA\Property(property="page", type="string", description="pagenumber", example="1")
     *          )
     *      ),
     *      @OA\Response(
     *          response=200,
     *          description="Successful operation",
     *          @OA\JsonContent(
     *              title="PaginatedInvoiceResponse",
     *              @OA\Property(property="current_page", type="integer", example=1),
     *              @OA\Property(
     *                  property="data",
     *                  type="array",
     *                  @OA\Items(ref="#/components/schemas/InvoiceResponse")
     *              ),
     *              @OA\Property(property="from", type="integer", example=1),
     *              @OA\Property(property="last_page", type="integer", example=1),
     *              @OA\Property(property="per_page", type="integer", example=1),
     *              @OA\Property(property="to", type="integer", example=1),
     *              @OA\Property(property="total", type="integer", example=1),
     *          )
     *      ),
     *      @OA\Response(response="401", ref="#/components/responses/UnauthorizedResponse"),
     *      @OA\Response(response="415", description="Unsupported Media Type: the criteria must be sent as `application/json`"),
     *      security={{ "apiAuth": {} }}
     * )
     */
    public function search(Request $request)
    {
        $q = $request->get('q');
        $isAdmin = app('auth')->parseToken()->getPayload()->get('role') == "admin";

        return $this->preferredFormat($this->invoiceService->searchInvoices($q, $isAdmin));
    }

    /**
     * @OA\Put(
     *      path="/invoices/{invoiceId}",
     *      operationId="updateInvoice",
     *      tags={"Invoice"},
     *      summary="Update specific invoice",
     *      description="Update specific invoice",
     *      @OA\Parameter(
     *          name="invoiceId",
     *          in="path",
     *          description="The invoiceId parameter in path",
     *          required=true,
     *          @OA\Schema(type="string")
     *      ),
     *      @OA\RequestBody(
     *          required=true,
     *          description="Invoice request object",
     *          @OA\JsonContent(ref="#/components/schemas/InvoiceRequest")
     *      ),
     *      @OA\Response(response="200", ref="#/components/responses/UpdateResponse"),
     *      @OA\Response(response="401", ref="#/components/responses/UnauthorizedResponse"),
     *      @OA\Response(response="404", ref="#/components/responses/ItemNotFoundResponse"),
     *      @OA\Response(response="405", ref="#/components/responses/MethodNotAllowedResponse"),
     *      @OA\Response(response="422", ref="#/components/responses/UnprocessableEntityResponse"),
     *      security={{ "apiAuth": {} }}
     * )
     */
    public function update(StoreInvoice $request, $id)
    {
        $this->invoiceService->updateInvoice($id, $request->all());

        return $this->preferredFormat(['success' => true], ResponseAlias::HTTP_OK);
    }

    /**
     * @OA\Patch(
     *      path="/invoices/{invoiceId}",
     *      operationId="patchInvoice",
     *      tags={"Invoice"},
     *      summary="Partially update specific invoice",
     *      description="Partially update specific invoice",
     *      @OA\Parameter(
     *          name="invoiceId",
     *          in="path",
     *          description="The invoiceId parameter in path",
     *          required=true,
     *          @OA\Schema(type="string")
     *      ),
     *      @OA\RequestBody(
     *          required=true,
     *          description="Partial invoice request object. Only fields to be updated should be included.",
     *          @OA\JsonContent(ref="#/components/schemas/InvoiceRequest")
     *      ),
     *      @OA\Response(response="200", ref="#/components/responses/UpdateResponse"),
     *      @OA\Response(response="401", ref="#/components/responses/UnauthorizedResponse"),
     *      @OA\Response(response="404", ref="#/components/responses/ItemNotFoundResponse"),
     *      @OA\Response(response="405", ref="#/components/responses/MethodNotAllowedResponse"),
     *      @OA\Response(response="422", ref="#/components/responses/UnprocessableEntityResponse"),
     *      security={{ "apiAuth": {} }}
     * )
     */
    public function patch(PatchInvoice $request, $id)
    {
        $this->invoiceService->patchInvoice($id, $request->validated());

        return $this->preferredFormat(['success' => true], ResponseAlias::HTTP_OK);
    }

}
