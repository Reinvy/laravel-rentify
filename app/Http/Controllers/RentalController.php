<?php

namespace App\Http\Controllers;

use App\Rental\Operations;
use App\Rental\Reservations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class RentalController
{
    public function __construct(private Reservations $bookings) {}

    public function catalog(Request $request, string $slug)
    {
        $tenant = DB::table('tenants')->where('slug', $slug)->firstOrFail();
        $branches = DB::table('branches')->where('tenant_id', $tenant->id)->where('open', true)->get();
        $branch = $branches->firstWhere('id', $request->integer('branch') ?: $branches->first()?->id);
        abort_unless($branch, 404, 'Cabang tidak tersedia');
        $request->validate(['category' => ['nullable', Rule::in(array_keys(Reservations::CHECKS))], 'start' => 'sometimes|date_format:Y-m-d', 'end' => 'required_with:start|date_format:Y-m-d|after:start', 'q' => 'nullable|string|max:80']);
        $start = $request->start ?? now($branch->timezone)->toDateString();
        $end = $request->end ?? now($branch->timezone)->addDay()->toDateString();
        $assets = $this->bookings->available($branch, $start, $end)
            ->when($request->filled('category'), fn ($q) => $q->where('category', $request->string('category')->toString()))
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$request->q.'%')->orWhere('spec', 'like', '%'.$request->q.'%')))
            ->orderBy('daily')->get();
        $kits = DB::table('kits')->where('branch_id', $branch->id)->where('active', true)->get()
            ->filter(fn ($kit) => ! array_diff(json_decode($kit->components, true), $assets->pluck('id')->all()));

        return view('rental.catalog', compact('kits', 'tenant', 'branches', 'branch', 'assets', 'start', 'end'));
    }

    public function quote(Request $request, string $slug)
    {
        $data = $request->validate([
            'branch' => 'required|integer', 'start' => 'required|date_format:Y-m-d', 'end' => 'required|date_format:Y-m-d|after:start',
            'kit' => 'nullable|integer', 'units' => 'required_without:kit|array|min:1|max:20', 'units.*' => 'required|integer|distinct',
            'method' => 'required|in:pickup,delivery', 'address' => 'required_if:method,delivery|nullable|string|max:240',
        ]);
        $tenant = DB::table('tenants')->where('slug', $slug)->firstOrFail();
        $branch = DB::table('branches')->where('tenant_id', $tenant->id)->where('id', $data['branch'])->firstOrFail();
        $quote = $this->bookings->quote($branch, $data);
        $reference = (string) Str::uuid();
        $expires = time() + 900;
        session()->put('offers', collect(session('offers', []))->filter(fn ($offer) => $offer['expires'] >= time())->slice(-9)->all());
        session()->put('offers.'.$reference, compact('quote', 'data', 'expires', 'slug'));

        return redirect('/t/'.$slug.'/quote/'.$reference);
    }

    public function review(string $slug, string $reference)
    {
        $offer = session('offers.'.$reference);
        abort_unless($offer && $offer['slug'] === $slug && $offer['expires'] >= time(), 410);
        $data = $offer['data'];
        $quote = $offer['quote'];
        $tenant = DB::table('tenants')->where('slug', $slug)->firstOrFail();
        $branch = DB::table('branches')->where('tenant_id', $tenant->id)->where('id', $data['branch'])->firstOrFail();

        return view('rental.quote', compact('quote', 'branch', 'tenant', 'data', 'reference'));
    }

    public function book(Request $request, string $slug, string $reference)
    {
        $offer = session('offers.'.$reference);
        abort_unless($offer && $offer['slug'] === $slug && $offer['expires'] >= time(), 410);
        $contact = $request->validate(['customer' => 'required|string|max:100', 'phone' => ['required', 'regex:/^[+0-9 ()-]{8,22}$/'], 'agree' => 'accepted']);
        $this->bookings->reserve($offer['data']['branch'], $offer['data'] + $contact, $offer['quote'], $reference);
        session()->put('orders.'.$reference, true);

        return redirect('/r/'.$reference);
    }

    public function restore(string $reference)
    {
        session()->put('orders.'.$reference, true);

        return redirect('/r/'.$reference);
    }

    public function receipt(Request $request, string $reference, Operations $ops)
    {
        abort_unless(session('orders.'.$reference), 404);
        $order = DB::table('rentals')->where('reference', $reference)->firstOrFail();
        $branch = DB::table('branches')->find($order->branch_id);
        if ($request->isMethod('post')) {
            $ops->change($branch, $reference, $request, 'guest');

            return redirect('/r/'.$reference);
        }
        $tenant = DB::table('tenants')->find($branch->tenant_id);
        $quote = json_decode($order->quote,true);
        $timeline = DB::table('rental_events')->where('rental_id',$order->id)->orderBy('id')->get();

        return view('rental.receipt',compact('tenant','branch','order','quote','timeline'));
    }
}
