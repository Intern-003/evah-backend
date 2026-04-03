<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $query = Product::with('category')
            ->where('is_active', true);

        if ($request->has('category')) {
            $query->whereHas('category', function ($q) use ($request) {
                $q->where('slug', $request->category)
                    ->where('is_active', true);
            });
        }

        $products = $query->orderByDesc('is_offer')->latest()->get();

        return response()->json([
            'success' => true,
            'products' => $products,
        ]);
    }

    public function show($id)
    {
        $product = Product::with('category')
            ->where('id', $id)
            ->where('is_active', true)
            ->first();

        if (! $product) {
            return response()->json([
                'success' => false,
                'message' => 'Product not found',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'product' => $product,
        ]);
    }

    public function related($id)
    {
        $product = Product::where('id', $id)
            ->where('is_active', true)
            ->first();

        if (! $product) {
            return response()->json([
                'success' => false,
                'message' => 'Product not found',
            ], 404);
        }

        $relatedProducts = Product::with('category')
            ->where('category_id', $product->category_id)
            ->where('id', '!=', $product->id)
            ->where('is_active', true)
            ->limit(4)
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'related_products' => $relatedProducts,
        ]);
    }

    public function newArrivals()
    {
        // 🔥 Last 3 days filter
        $dateLimit = Carbon::now()->subDays(10);

        $products = Product::with('category')
            ->where('is_active', true)
            ->where('created_at', '>=', $dateLimit)
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'products' => $products,
        ]);
    }
}
