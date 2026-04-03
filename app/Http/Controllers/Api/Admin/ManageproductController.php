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
                'sale_price' => 'required|numeric|lt:price',
                'description' => 'nullable|string',
                'image' => 'required|image|mimes:jpg,jpeg,png,webp|max:2048',

                'instagram' => 'nullable|url',
                'facebook' => 'nullable|url',
                'pinterest' => 'nullable|url',
                'linkedin' => 'nullable|url',
                'twitter' => 'nullable|url',
                'youtube' => 'nullable|url',
                'is_offer' => 'nullable|boolean',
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
            'slug' => Str::slug($request->name).'-'.time(),
            'category_id' => $request->category_id,
            'type' => $request->type,
            'longevity' => $request->longevity,
            'price' => $request->price,
            'sale_price' => $request->sale_price,
            'description' => $request->description,
            'image' => 'products/'.$imageName,

            'instagram' => $request->instagram,
            'facebook' => $request->facebook,
            'pinterest' => $request->pinterest,
            'linkedin' => $request->linkedin,
            'twitter' => $request->twitter,
            'youtube' => $request->youtube,
            'is_offer' => $request->is_offer ?? false,
            'is_active' => true,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Product added successfully',
            'product' => $product,
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $product = Product::find($id);

        if (! $product) {
            return response()->json([
                'success' => false,
                'message' => 'Product not found',
            ], 404);
        }

        $validator = Validator::make(
            $request->all(),
            [
                'name' => 'required|string|max:255',
                'category_id' => 'required|exists:categories,id',
                'type' => 'required|string',
                'longevity' => 'nullable|string',
                'price' => 'required|numeric',
                'sale_price' => 'required|numeric|lt:price',
                'description' => 'nullable|string',
                'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',

                'instagram' => 'nullable|url',
                'facebook' => 'nullable|url',
                'pinterest' => 'nullable|url',
                'linkedin' => 'nullable|url',
                'twitter' => 'nullable|url',
                'youtube' => 'nullable|url',
                'is_offer' => 'nullable|boolean',
            ]
        );

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        /* ================= IMAGE UPDATE ================= */

        if ($request->hasFile('image')) {

            // delete old image
            if ($product->image && Storage::disk('public')->exists($product->image)) {
                Storage::disk('public')->delete($product->image);
            }

            $image = $request->file('image');

            $imageName = time().'-'.Str::slug($request->name).'.'.$image->getClientOriginalExtension();

            $image->storeAs('products', $imageName, 'public');

            $product->image = 'products/'.$imageName;
        }

        /* ================= UPDATE ALL FIELDS ================= */

        $product->update([
            'name' => $request->name,
            'slug' => Str::slug($request->name).'-'.time(), // same logic as store
            'category_id' => $request->category_id,
            'type' => $request->type,
            'longevity' => $request->longevity,
            'price' => $request->price,
            'sale_price' => $request->sale_price,
            'description' => $request->description,

            'instagram' => $request->instagram,
            'facebook' => $request->facebook,
            'pinterest' => $request->pinterest,
            'linkedin' => $request->linkedin,
            'twitter' => $request->twitter,
            'youtube' => $request->youtube,
            'is_offer' => $request->is_offer ?? $product->is_offer,
            'is_active' => $request->is_active ?? $product->is_active, // NEW (important)
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Product updated successfully',
            'product' => $product,
        ]);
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
