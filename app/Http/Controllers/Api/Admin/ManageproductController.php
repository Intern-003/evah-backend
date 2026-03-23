<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class ManageproductController extends Controller
{
    public function store(Request $request)
    {
        $validator = Validator::make(
            $request->all(),
            [
                'name' => 'required|string|max:255',
                'category_id' => 'required|exists:categories,id',
                'type' => 'required|string',
                'longevity' => 'nullable|string',
                'price' => 'required|numeric',
                'sale_price' => 'nullable|numeric',
                'description' => 'nullable|string',
                'image' => 'required|image|mimes:jpg,jpeg,png,webp|max:2048',
            ]
        );

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $image = $request->file('image');
        $imageName = time().'-'.Str::slug($request->name).'.'.$image->getClientOriginalExtension();

        $image->storeAs('products', $imageName, 'public');

        $product = Product::create([
            'name' => $request->name,
            // 'slug' => Str::slug($request->name),
            'slug' => Str::slug($request->name).'-'.time(),
            'category_id' => $request->category_id,
            'type' => $request->type,
            'longevity' => $request->longevity,
            'price' => $request->price,
            'sale_price' => $request->sale_price,
            'description' => $request->description,
            'image' => 'products/'.$imageName,
            'is_active' => true,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Product added successfully',
            'product' => $product,
        ], 201);
    }

    public function destroy($id)
    {
        $product = Product::find($id);

        if (! $product) {
            return response()->json([
                'success' => false,
                'message' => 'Product not found',
            ], 404);
        }

        // delete image from storage
        if ($product->image && Storage::disk('public')->exists($product->image)) {
            Storage::disk('public')->delete($product->image);
        }

        $product->delete();

        return response()->json([
            'success' => true,
            'message' => 'Product deleted successfully',
        ]);
    }
}
