<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreBookingRequest;
use App\Http\Requests\StorePaymentRequest;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
use App\Models\Transaction;
use App\Rental\Price;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FrontController extends Controller
{
    //

    public function index()
    {
        if (DB::table('tenants')->exists()) {
            return view('rental.home', ['tenants' => DB::table('tenants')->orderBy('name')->get()]);
        }
        $categories = Category::all();
        $products = Product::latest()->take(6)->get();
        $randomProducts = Product::inRandomOrder()->take(6)->get();

        return view('index', compact('categories', 'products', 'randomProducts'));
    }

    public function category(Category $category)
    {
        session()->put('category_id', $category->id);

        return view('brands', compact('category'));
    }

    public function brand(Brand $brand)
    {
        $category = Category::find(session()->get('category_id'));
        $products = Product::where('brand_id', $brand->id)
            ->where('category_id', $category->id)
            ->latest()
            ->get();

        return view('gadgets', compact('products', 'brand', 'category'));
    }

    public function details(Product $product)
    {
        return view('details', compact('product'));
    }

    public function booking(Product $product)
    {
        $stores = Store::where('is_open', true)->get();

        return view('booking', compact('product', 'stores'));
    }

    public function bookingSave(StoreBookingRequest $request, Product $product)
    {

        $bookingData = $request->only([
            'duration',
            'started_at',
            'store_id',
            'delivery_method',
            'address',
        ]);
        $bookingData['address'] ??= '';
        session()->put('booking.'.$product->id, $bookingData);

        return redirect()->route('checkout', $product->slug);
    }

    public function checkout(Product $product)
    {
        $data = session('booking.'.$product->id);
        abort_unless($data, 409);
        $quote = Price::total((int) round($product->price * $data['duration']), config('rental.tax_bps'), config('rental.insurance'));
        $key = (string) Str::uuid();
        session()->put('checkout.'.$key, $data + ['quote' => $quote, 'product_id' => $product->id, 'expires' => time() + 900]);

        return view('checkout', ['product' => $product, 'subTotal' => $quote['subtotal'], 'insurance' => $quote['insurance'],
            'totalPpn' => $quote['tax'], 'grandTotal' => $quote['total'], 'key' => $key]);
    }

    public function checkoutStore(StorePaymentRequest $request)
    {
        $key = $request->validate(['checkout_key' => 'required|uuid'])['checkout_key'];
        $bookingData = session()->pull('checkout.'.$key);
        abort_unless($bookingData && $bookingData['expires'] >= time(), 409);
        $duration = (int) $bookingData['duration'];
        $startedDate = Carbon::parse($bookingData['started_at']);
        $productDetail = Product::findOrFail($bookingData['product_id']);
        $grandTotal = $bookingData['quote']['total'];
        $bookingTransactionId = null;

        DB::transaction(function () use ($request, &$bookingTransactionId, $duration, $bookingData, $grandTotal, $productDetail, $startedDate) {
            Store::where('is_open', true)->lockForUpdate()->findOrFail($bookingData['store_id']);
            $end = $startedDate->copy()->addDays($duration);
            $occupied = Transaction::where('store_id', $bookingData['store_id'])->where('product_id', $productDetail->id)
                ->where('started_at', '<', $end->toDateString())->where('ended_at', '>', $startedDate->toDateString())->exists();
            abort_if($occupied, 409, 'Jadwal tidak tersedia.');
            $validated = $request->validated();
            $validated['quote'] = $bookingData['quote'];

            if ($request->hasFile('proof')) {
                $proofPath = $request->file('proof')->store('proofs', 'private');
                abort_unless($proofPath, 500);
                $validated['proof'] = $proofPath;
            }

            $endedDate = $startedDate->copy()->addDays($duration);

            $validated['started_at'] = $startedDate;
            $validated['ended_at'] = $endedDate;
            $validated['duration'] = $duration;
            $validated['total_amount'] = $grandTotal;
            $validated['store_id'] = $bookingData['store_id'];
            $validated['product_id'] = $bookingData['product_id'];
            $validated['delivery_method'] = $bookingData['delivery_method'];
            $validated['address'] = $bookingData['address'];
            $validated['is_paid'] = false;
            $validated['trx_id'] = Transaction::generateUniqueTrxId();

            $newBooking = Transaction::create($validated);

            $bookingTransactionId = $newBooking->id;
        });

        session()->put('receipt.'.$bookingTransactionId, true);

        return redirect()->route('success.booking', $bookingTransactionId);
    }

    public function successBooking(Transaction $transaction)
    {
        abort_unless(session('receipt.'.$transaction->id), 404);

        return view('success_booking', compact('transaction'));
    }

    public function transactions()
    {
        return view('transactions');
    }

    public function transactionsDetails(Request $request)
    {
        $request->validate([
            'trx_id' => ['required', 'string', 'max:255'],
            'phone_number' => ['required', 'string', 'max:255'],
        ]);

        $trx_id = $request->input('trx_id');
        $phone_number = $request->input('phone_number');

        $details = Transaction::with(['store', 'product'])
            ->where('trx_id', $trx_id)
            ->where('phone_number', $phone_number)
            ->first();

        if (! $details) {
            return redirect()->back()->withErrors(['error' => 'Transaction not found.']);
        }

        $insurance = $details->quote['insurance'] ?? null;
        $totalPpn = $details->quote['tax'] ?? null;
        $subTotal = $details->quote['subtotal'] ?? null;

        return view('transactions_details', compact('details', 'totalPpn', 'subTotal', 'insurance'));
    }
}
