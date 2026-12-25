<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Rental\Operations;
use App\Rental\Reservations;
use App\Rental\Subscription;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class StudioController
{
    public function __construct(private Reservations $bookings) {}

    public function login(Request $request)
    {
        if ($request->isMethod('post')) {
            $credentials = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
            Reservations::check(Auth::attempt($credentials), 'Email atau kata sandi salah.');
            $request->session()->regenerate();

            return redirect('/studio');
        }

        return view('rental.login');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    public function index()
    {
        $branches = DB::table('memberships as m')->join('branches as b', 'm.tenant_id', '=', 'b.tenant_id')
            ->join('tenants as t', 'm.tenant_id', '=', 't.id')->where('m.user_id', auth()->id())
            ->where(fn ($q) => $q->whereNull('m.branch_id')->orWhereColumn('m.branch_id', 'b.id'))
            ->select('b.id', 'b.name', 't.name as tenant', 'm.role')->get();

        return view('rental.index', compact('branches'));
    }

    private function access(int $id): array
    {
        $branch = DB::table('branches')->where('id', $id)->firstOrFail();
        $member = DB::table('memberships')->where('user_id', auth()->id())->where('tenant_id', $branch->tenant_id)
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $id))->first();
        abort_unless($member, 403);

        return [$branch, $member->role];
    }

    public function dashboard(int $id, Request $request, Operations $ops)
    {
        [$branch,$role] = $this->access($id);
        $tenant = DB::table('tenants')->find($branch->tenant_id);
        $invoices = $role === 'owner' ? DB::table('subscription_invoices')->where('tenant_id', $tenant->id)->latest('id')->limit(12)->get() : [];
        $assets = DB::table('assets')->where('branch_id', $id)->orderBy('name')->get();
        $kits = DB::table('kits')->where('branch_id', $id)->where('active', true)->get();
        $orders = DB::table('rentals')->where('branch_id', $id)->orderByDesc('id')->paginate(20);
        $events = DB::table('rental_events')->where('branch_id', $id);
        $cash = (clone $events)->sum('amount');
        $history = $events->latest('id')->limit(15)->get();
        $selected = null;
        $items = [];
        if ($request->filled('order')) {
            $selected = DB::table('rentals')->where('branch_id', $id)->where('reference', $request->order)->firstOrFail();
            $items = $this->bookings->items($selected->id);
        }
        $day = now($branch->timezone)->toDateString();
        $schedule = DB::table('rentals')->where('branch_id', $id)->whereIn('status', ['confirmed', 'out', 'inspection', 'review'])->orderBy('start')->get();

        return view('rental.dashboard', compact('invoices', 'kits', 'tenant', 'role', 'branch', 'assets', 'orders', 'cash', 'history', 'selected', 'items', 'day', 'schedule', 'ops'));
    }

    public function change(Request $request, int $id, string $reference, Operations $ops)
    {
        [$branch,$role] = $this->access($id);
        $ops->change($branch, $reference, $request, $role);

        return redirect('/studio/'.$id.'?order='.$reference.'#detail')->with('message', 'Perubahan tersimpan.');
    }

    public function report(int $id, Request $request)
    {
        [$branch,$role] = $this->access($id);
        abort_unless($role === 'owner', 403);
        $request->validate(['day' => 'required|date_format:Y-m-d']);
        $from = CarbonImmutable::parse($request->day, $branch->timezone);
        $events = DB::table('rental_events as e')->leftJoin('rentals as r', 'r.id', '=', 'e.rental_id')
            ->where('e.branch_id', $id)->where('e.created_at', '>=', $from->utc())->where('e.created_at', '<', $from->addDay()->utc())
            ->whereNotNull('e.payment_ref')->select('e.*', 'r.reference')->orderBy('e.id');

        return response()->streamDownload(function () use ($events, $branch) {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['Waktu lokal', 'Pesanan', 'Aksi', 'Referensi', 'Nominal IDR', 'ID petugas'], ',', '"', '');
            $total = 0;
            foreach ($events->cursor() as $row) {
                $total += $row->amount;
                $ref = preg_match('/^[a-zA-Z0-9]/', $row->payment_ref) ? $row->payment_ref : "'".$row->payment_ref;
                fputcsv($file, [Carbon::parse($row->created_at)->timezone($branch->timezone)->toDateTimeString(), $row->reference, $row->action, $ref, $row->amount, $row->user_id], ',', '"', '');
            }
            fputcsv($file, ['Total kas bersih', '', '', '', $total, ''], ',', '"', '');
            fclose($file);
        }, 'kas-'.$id.'-'.$request->day.'.csv', ['Content-Type' => 'text/csv']);
    }

    public function evidence(int $id, string $reference, int $item, string $stage)
    {
        $this->access($id);
        $order = DB::table('rentals')->where('branch_id', $id)->where('reference', $reference)->firstOrFail();
        $row = DB::table('rental_items')->where('rental_id', $order->id)->where('id', $item)->firstOrFail();
        $photo = json_decode($row->$stage ?? '{}', true)['photo'] ?? null;
        abort_unless($photo, 404);

        return Storage::disk('private')->download($photo);
    }

    public function proof(int $id, string $reference)
    {
        [, $role] = $this->access($id);
        abort_if($role === 'warehouse', 403);
        $order = DB::table('rentals')->where('branch_id', $id)->where('reference', $reference)->whereNotNull('proof')->firstOrFail();

        return Storage::disk('private')->download($order->proof);
    }

    public function manage(int $id, Request $request)
    {
        [$branch,$role] = $this->access($id);
        $action = $request->validate(['action' => 'required|in:settings,staff,asset,branch,service,ready,kit,retire,pricing'])['action'];
        abort_unless($role === 'owner' || ($role === 'warehouse' && in_array($action, ['service', 'ready'])), 403);
        $tenant = $branch->tenant_id;
        DB::transaction(function () use ($id, $request, $branch, $tenant, $action) {
            DB::table('branches')->where('id', $id)->lockForUpdate()->first();
            $account = DB::table('tenants')->where('id', $tenant)->lockForUpdate()->firstOrFail();
            $note = null;
            switch ($action) {
                case 'settings':
                    $data = $request->validate(['timezone' => 'required|in:Asia/Jakarta,Asia/Makassar,Asia/Jayapura', 'delivery_fee' => 'required|integer|between:0,100000000', 'buffer_days' => 'required|integer|between:0,30', 'tax_bps' => 'required|integer|between:0,10000', 'payment_info' => 'nullable|string|max:500', 'terms' => 'nullable|string|max:2000']);
                    DB::table('branches')->where('id', $id)->update($data + ['open' => $request->boolean('open')]);
                    break;
                case 'staff':
                    $data = $request->validate(['email' => 'required|email|exists:users,email', 'role' => 'required|in:cashier,warehouse,revoke']);
                    $user = User::where('email', $data['email'])->firstOrFail();
                    $query = DB::table('memberships')->where('tenant_id', $tenant)->where('user_id', $user->id);
                    Reservations::check((clone $query)->value('role') !== 'owner', 'Pemilik tidak dapat diganti di sini.');
                    if ($data['role'] !== 'revoke' && ! (clone $query)->exists()) {
                        Subscription::checkLimit($account, 'memberships');
                    }
                    $query->delete();
                    if ($data['role'] !== 'revoke') {
                        DB::table('memberships')->insert(['tenant_id' => $tenant, 'branch_id' => $id, 'user_id' => $user->id, 'role' => $data['role']]);
                    }
                    $note = $user->id.' • '.$data['role'];
                    break;
                case 'branch':
                    Subscription::checkLimit($account, 'branches');
                    $name = $request->validate(['name' => ['required', 'string', 'max:100', Rule::unique('branches')->where('tenant_id', $tenant)]])['name'];
                    DB::table('branches')->insert(['name' => $name, 'tenant_id' => $tenant]);
                    $note = $name;
                    break;
                case 'kit':
                    $data = $request->validate(['name' => 'required|string|max:100', 'daily' => 'required|integer|between:1,100000000', 'components' => 'required|array|min:2|max:20', 'components.*' => 'required|integer|distinct']);
                    $valid = DB::table('assets')->where('branch_id', $id)->where('category', '!=', 'Kendaraan')->whereIn('id', $data['components'])->pluck('id');
                    Reservations::check($valid->count() === count($data['components']), 'Pilih komponen nonkendaraan dari cabang ini.');
                    $data['components'] = $valid->toJson();
                    DB::table('kits')->insert($data + ['branch_id' => $id]);
                    $note = $data['name'];
                    break;
                case 'retire':
                    $note = 'Paket #'.$request->integer('kit');
                    DB::table('kits')->where('branch_id', $id)->where('id', $request->integer('kit'))->update(['active' => false]);
                    break;
                case 'pricing':
                    $asset = DB::table('assets')->where('branch_id', $id)->where('id', $request->integer('asset'))->firstOrFail();
                    $values = $request->validate(['daily' => 'required|integer|between:1,100000000', 'deposit' => 'required|integer|between:0,100000000', 'spec' => 'nullable|string|max:200', 'valid_until' => [Rule::requiredIf($asset->category === 'Kendaraan'), 'nullable', 'date_format:Y-m-d']]);
                    DB::table('assets')->where('id', $asset->id)->update($values + ['updated_at' => now()]);
                    $note = $asset->code.' • '.$values['daily'].'/hari';
                    break;
                case 'asset':
                    Subscription::checkLimit($account, 'assets');
                    $data = $request->validate([
                        'name' => 'required|string|max:100', 'spec' => 'nullable|string|max:200', 'category' => ['required', Rule::in(array_keys(Reservations::CHECKS))],
                        'code' => ['required', 'alpha_dash', 'max:40', Rule::unique('assets')->where('tenant_id', $tenant)],
                        'identifier' => ['required', 'string', 'max:80', Rule::unique('assets')->where('tenant_id', $tenant)],
                        'daily' => 'required|integer|between:1,100000000', 'deposit' => 'required|integer|between:0,100000000',
                        'service_on' => 'nullable|date_format:Y-m-d', 'valid_until' => 'required_if:category,Kendaraan|nullable|date_format:Y-m-d',
                    ]);
                    $rules = $data['category'] === 'Kendaraan' ? $request->validate(['licence' => 'required|in:A,C,C1,C2,B1,B2', 'km_limit' => 'required|integer|between:0,5000', 'km_price' => 'required|integer|between:0,100000', 'service_km' => 'nullable|integer|min:0']) : [];
                    $request->validate(['photo' => 'nullable|image|mimes:jpeg,png,webp|max:3072']);
                    $image = $request->file('photo')?->store('catalog/'.$tenant, 'public');
                    DB::table('assets')->insert($data + ['image' => $image, 'tenant_id' => $tenant, 'branch_id' => $id, 'details' => json_encode($rules), 'created_at' => now(), 'updated_at' => now()]);
                    $note = $data['code'];
                    break;
                default:
                    $input = $request->validate(['asset' => 'required|integer', 'note' => 'required|string|max:255', 'service_on' => 'nullable|date_format:Y-m-d|after:today']);
                    $asset = DB::table('assets')->where('branch_id', $id)->where('id', $input['asset'])->firstOrFail();
                    $updates = ['state' => $action, 'updated_at' => now()];
                    if ($action === 'ready') {
                        $updates['service_on'] = $input['service_on'] ?? null;
                    }
                    DB::table('assets')->where('id',$asset->id)->update($updates);
                    $note = $asset->code.' • '.$input['note'];
            }
            $this->bookings->record($branch,$action,null,$note);
        });

        return redirect('/studio/'.$id)->with('message','Perubahan tersimpan.');
    }
}
