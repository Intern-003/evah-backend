<?php
namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use App\Models\ProductVariant;

class ManageproductController extends Controller
{
    public function store(Request $request)
    {
        $validator = Validator::make(
            $request->all(),
            [
                'name' => 'required|string|max:255',
                'slug' => 'required|string|max:255',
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
        //$imageName = time().'-'.Str::slug($request->name).'.'.$image->getClientOriginalExtension();
        $imageName = time().'-'.Str::slug($request->name).'.webp';
        $image->storeAs('products', $imageName, 'public');

        $product = Product::create([
            'name' => $request->name,
            // 'slug' => Str::slug($request->name).'-'.time(),
            'slug' => $request->slug,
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
                'slug' => 'required|string|max:255',
                'category_id' => 'required|exists:categories,id',
                'type' => 'required|string',
                'longevity' => 'nullable|string',
                'price' => 'required|numeric',
                'sale_price' => 'required|numeric|lt:price',
                'description' => 'nullable|string',
                'image' => 'nullable|image|mimes:webp|max:2048',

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
            // 'slug' => Str::slug($request->name).'-'.time(),
            'slug' => $request->slug,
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
    
    public function variants($productId)
{
    $product = Product::find($productId);

    if (! $product) {
        return response()->json([
            'success' => false,
            'message' => 'Product not found',
        ], 404);
    }

    $variants = $product->variants()
        ->orderBy('sort_order')
        ->orderBy('id')
        ->get();

    return response()->json([
        'success' => true,
        'product' => [
            'id' => $product->id,
            'name' => $product->name,
        ],
        'variants' => $variants,
    ]);
}

public function storeVariant(Request $request, $productId)
{
    $product = Product::find($productId);

    if (! $product) {
        return response()->json([
            'success' => false,
            'message' => 'Product not found',
        ], 404);
    }

    $validator = Validator::make($request->all(), [
        'name' => 'required|string|max:100',
        'price' => 'required|numeric|min:0',
        'sale_price' => 'nullable|numeric|min:0|lt:price',
        'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096',
        'sort_order' => 'nullable|integer|min:0',
        'is_active' => 'nullable|boolean',
    ]);

    if ($validator->fails()) {
        return response()->json([
            'success' => false,
            'errors' => $validator->errors(),
        ], 422);
    }

    $name = trim($request->name);

    $exists = ProductVariant::where('product_id', $product->id)
        ->where('name', $name)
        ->exists();

    if ($exists) {
        return response()->json([
            'success' => false,
            'message' => 'This variant already exists for this product.',
        ], 422);
    }

    $imagePath = null;

    if ($request->hasFile('image')) {

        $image = $request->file('image');

        $imageName = time()
            . '-' . Str::slug($product->name)
            . '-' . Str::slug($name)
            . '.' . $image->getClientOriginalExtension();

        $image->storeAs(
            'products/variants',
            $imageName,
            'public'
        );

        $imagePath = 'products/variants/' . $imageName;
    }

    $variant = ProductVariant::create([
        'product_id' => $product->id,
        'name' => $name,
        'price' => $request->price,
        'sale_price' => $request->sale_price,
        'image' => $imagePath,
        'sort_order' => $request->sort_order ?? 0,
        'is_active' => $request->has('is_active')
            ? (bool) $request->is_active
            : true,
    ]);

    return response()->json([
        'success' => true,
        'message' => 'Product variant added successfully',
        'variant' => $variant,
    ], 201);
}

public function updateVariant(Request $request, $variantId)
{
    $variant = ProductVariant::with('product')->find($variantId);

    if (! $variant) {
        return response()->json([
            'success' => false,
            'message' => 'Product variant not found',
        ], 404);
    }

    $validator = Validator::make($request->all(), [
        'name' => 'required|string|max:100',
        'price' => 'required|numeric|min:0',
        'sale_price' => 'nullable|numeric|min:0|lt:price',
        'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096',
        'sort_order' => 'nullable|integer|min:0',
        'is_active' => 'nullable|boolean',
    ]);

    if ($validator->fails()) {
        return response()->json([
            'success' => false,
            'errors' => $validator->errors(),
        ], 422);
    }

    $name = trim($request->name);

    $duplicate = ProductVariant::where('product_id', $variant->product_id)
        ->where('name', $name)
        ->where('id', '!=', $variant->id)
        ->exists();

    if ($duplicate) {
        return response()->json([
            'success' => false,
            'message' => 'Another variant with this name already exists.',
        ], 422);
    }

    if ($request->hasFile('image')) {

        if (
            $variant->image &&
            Storage::disk('public')->exists($variant->image)
        ) {
            Storage::disk('public')->delete($variant->image);
        }

        $image = $request->file('image');

        $imageName = time()
            . '-' . Str::slug($variant->product->name)
            . '-' . Str::slug($name)
            . '.' . $image->getClientOriginalExtension();

        $image->storeAs(
            'products/variants',
            $imageName,
            'public'
        );

        $variant->image = 'products/variants/' . $imageName;
    }

    $variant->name = $name;
    $variant->price = $request->price;
    $variant->sale_price = $request->sale_price;

    if ($request->has('sort_order')) {
        $variant->sort_order = $request->sort_order;
    }

    if ($request->has('is_active')) {
        $variant->is_active = (bool) $request->is_active;
    }

    $variant->save();

    return response()->json([
        'success' => true,
        'message' => 'Product variant updated successfully',
        'variant' => $variant->fresh(),
    ]);
}

public function destroyVariant($variantId)
{
    $variant = ProductVariant::find($variantId);

    if (! $variant) {
        return response()->json([
            'success' => false,
            'message' => 'Product variant not found',
        ], 404);
    }

    if (
        $variant->image &&
        Storage::disk('public')->exists($variant->image)
    ) {
        Storage::disk('public')->delete($variant->image);
    }

    $variant->delete();

    return response()->json([
        'success' => true,
        'message' => 'Product variant deleted successfully',
    ]);
}
}
