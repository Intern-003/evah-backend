<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Whishlist;
use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class WishlistController extends Controller
{
   /*  public function add(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'product_id' => 'required|exists:products,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        $user = auth()->user();

        $wishlist = Whishlist::firstOrCreate([
            'user_id' => $user->id,
            'product_id' => $request->product_id,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Product added to wishlist successfully.',
            'data' => $wishlist,
        ], 200);
    }*/
    
       public function index(Request $request)
    {
        $wishlist = Whishlist::with([
            'product',
        ])
        ->where('user_id', $request->user()->id)
        ->latest()
        ->get();
    
        return response()->json([
            'success' => true,
            'message' => 'Wishlist products fetched successfully.',
            'total' => $wishlist->count(),
            'wishlist' => $wishlist,
        ], 200);
    }

      public function add(Request $request)
    {
        $request->validate([
           'product_id' => 'required|exists:products,id',
        ]);

        $user = $request->user();
        $exists = Whishlist::where('user_id', $user->id)
            ->where('product_id', $request->product_id)
            ->first();

        if ($exists) {
            return response()->json([
                'success' => false,
                'message' => 'Product already in wishlist',
            ]);
        }

        Whishlist::create([
            'user_id'    => $user->id,
            'product_id' => $request->product_id,
       ]);

        return response()->json([
            'success' => true,
            'message' => 'Added to wishlist',
        ]);
    }

    public function remove($id, Request $request)
    {
        $wishlist = Whishlist::where('id', $id)
            ->where('user_id', $request->user()->id)
            ->first();
        if (! $wishlist) {
            return response()->json([
                'success' => false,
                'id'      => $id,
                'message' => 'Item not found',
            ]);
        }

        $wishlist->delete();
        return response()->json([
            'success' => true,
            'message' => 'Removed from wishlist',
        ]);
    }
}