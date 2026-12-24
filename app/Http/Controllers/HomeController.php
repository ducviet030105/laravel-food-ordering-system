<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function index()
    {
        $base = fn () => Product::with('category')->available();

        return view('home', [
            'categories' => Category::withCount('products')->orderBy('name')->get(),
            'featured' => $base()->where('is_featured', true)->latest()->take(4)->get(),
            'bestSellers' => Product::with('category')->available()
                ->withSum('orderItems as sold', 'quantity')
                ->orderByDesc('sold')->take(4)->get(),
            'newest' => $base()->latest()->take(4)->get(),
            'deals' => $base()->onSale()->orderByDesc('old_price')->take(4)->get(),
        ]);
    }

    /** Dữ liệu cho vòng quay chọn món ngẫu nhiên (tối đa 8 món còn hàng). */
    public function spinItems(Request $request): JsonResponse
    {
        $query = Product::with('category')->available();

        if ($slug = $request->query('category')) {
            $query->whereHas('category', fn ($q) => $q->where('slug', $slug));
        }

        $items = $query->inRandomOrder()->take(8)->get()->map(fn (Product $p) => [
            'id' => $p->id,
            'name' => $p->name,
            'price' => Money::vnd($p->price),
            'emoji' => $p->category->icon ?? '🍽️',
            'image' => $p->image_url,
            'url' => route('shop.show', $p),
            'add_url' => route('cart.add', $p),
        ]);

        return response()->json(['items' => $items]);
    }
}
