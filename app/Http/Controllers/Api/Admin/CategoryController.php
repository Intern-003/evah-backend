<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CategoryController extends Controller
{
    public function store(Request $request)
    {
        $validator = Validator::make(
            $request->all(),
            [
                'name' => 'required|string|max:255|unique:categories,name',
                'parent_id' => 'nullable|exists:categories,id',
            ],
            [
                'name.required' => 'Category name is required',
                'name.unique' => 'This category already exists',
            ]
        );

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $category = Category::create([
            'name' => $request->name,
            'slug' => Str::slug($request->name),
            'is_active' => true,
            'parent_id' => $request->parent_id,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Category added successfully',
            'category' => $category,
        ]);
    }

    public function index()
    {
        return response()->json([
            'success' => true,
            'categories' => Category::latest()->get(),
        ]);
    }

    /* ================= DELETE ================= */

    public function destroy($id)
    {

        $category = Category::findOrFail($id);

        if (Category::where('parent_id', $id)->exists()) {

            return response()->json([
                'success' => false,
                'message' => 'Delete child categories first',
            ], 422);
        }

        $category->delete();

        return response()->json([
            'success' => true,
            'message' => 'Category deleted successfully',
        ]);
    }
}
