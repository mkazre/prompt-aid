<?php

namespace App\Http\Controllers;

use App\Models\Pharmacy;
use App\Models\PrescriptionUpload;
use App\Services\Pharmacy\OrderService;
use Illuminate\Http\Request;
use RuntimeException;

class PharmacyPageController extends Controller
{
    public function index(\Illuminate\Http\Request $request)
    {
        // Optional "near me": ?lat=&lng=&radius_km= (see dispatch/radius-filter partial).
        $geo = $request->filled('radius_km') ? \App\Support\GeoRadius::fromRequest($request) : null;

        return view('pharmacies.index', [
            'pharmacies' => Pharmacy::where('status', 'active')
                ->when($geo, fn ($q) => \App\Support\GeoRadius::box($q, 'lat', 'lng', $geo))
                ->when(trim((string) $request->query('search')) !== '', function ($q) use ($request) {
                    $like = '%'.addcslashes(trim((string) $request->query('search')), '%_\\').'%';
                    $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('city', 'like', $like)->orWhere('address', 'like', $like));
                })
                ->withCount('products')->paginate(12)->withQueryString(),
        ]);
    }

    public function show(Pharmacy $pharmacy)
    {
        // Grouped by category name below (a product can carry several), so
        // the categories are eager loaded here rather than sorted in SQL.
        $products = $pharmacy->products()
            ->where('is_active', true)
            ->with('serviceCategories')
            ->get()
            ->sortBy(fn ($product) => $product->serviceCategories->first()?->name ?? '');

        return view('pharmacies.show', [
            'pharmacy' => $pharmacy,
            'products' => $products,
        ]);
    }

    public function checkout(Request $request, Pharmacy $pharmacy, OrderService $orderService)
    {
        $data = $request->validate([
            'qty' => ['required', 'array'],
            'qty.*' => ['nullable', 'integer', 'min:0'],
            'delivery_address' => ['required', 'string'],
            'prescription' => ['nullable', 'file', 'max:10240'],
            'promo_code' => ['nullable', 'string', 'max:40'],
        ]);

        $items = collect($data['qty'])
            ->filter(fn ($qty) => (int) $qty > 0)
            ->map(fn ($qty, $productId) => ['product_id' => (int) $productId, 'qty' => (int) $qty])
            ->values()
            ->all();

        if (empty($items)) {
            return back()->withErrors(['qty' => 'Please select at least one item.']);
        }

        $prescription = null;
        if ($request->hasFile('prescription')) {
            $path = $request->file('prescription')->store('prescriptions', 'public');
            $prescription = PrescriptionUpload::query()->create([
                'patient_profile_id' => $request->user()->patientProfile->id,
                'file_path' => $path,
                'status' => 'pending_review',
            ]);
        }

        try {
            $order = $orderService->checkout(
                $request->user()->patientProfile,
                $pharmacy,
                $items,
                $data['delivery_address'],
                null,
                null,
                $prescription,
                $data['promo_code'] ?? null,
            );
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors(['qty' => $e->getMessage()]);
        }

        // Payable now → straight to My orders with the payment sheet open.
        if ($order->status === \App\Models\Order::STATUS_PENDING_PAYMENT && $order->payment_status === 'unpaid' && (float) $order->total > 0) {
            return redirect()->to(route('account.orders').'?pay=order:'.$order->id)
                ->with('success', "Order {$order->order_no} placed — complete your payment below.");
        }

        return redirect()->route('dashboard')->with('success', "Order {$order->order_no} placed! Track it from your dashboard.");
    }
}
