<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;

class DashboardController extends Controller
{
    public function index()
    {
        // Orders
        $orders = Order::latest()->take(5)->get();

        // Revenue
        $revenue = Order::sum('total');

        // Counts
        $totalOrders = Order::count();
        $totalUsers = User::where('role', 'user')->count();
        $totalProducts = Product::count();

        // Recent Orders
        $recentOrders = $orders->map(function ($order) {
            return [
                'id' => $order->order_number,
                'customer' => $order->name,
                'total' => $order->total,
                'status' => $order->status,
            ];
        });

        // Reviews (latest 5)
        $reviews = Review::with('user')
            ->latest()
            ->take(5)
            ->get();

        $recentReviews = $reviews->map(function ($review) {
            return [
                'user' => $review->user->name ?? 'User',
                'rating' => $review->rating,
                'comment' => $review->comment,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => [
                'revenue' => $revenue,
                'orders' => $totalOrders,
                'customers' => $totalUsers,
                'products' => $totalProducts,
                'recent_orders' => $recentOrders,
                'recent_reviews' => $recentReviews,
            ],
        ]);
    }
}
