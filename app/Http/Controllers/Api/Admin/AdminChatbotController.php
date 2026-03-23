<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChatbotQuestion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class AdminChatbotController extends Controller
{
    /* ================= LIST ================= */

    public function index()
    {
        return response()->json([
            'success' => true,
            'questions' => ChatbotQuestion::latest()->get(),
        ]);
    }

    /* ================= STORE ================= */

    public function store(Request $request)
    {

        $validator = Validator::make($request->all(), [
            'question' => 'required',
            'answer' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $chat = ChatbotQuestion::create([
            'question' => $request->question,
            'answer' => $request->answer,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Chatbot question added',
            'data' => $chat,
        ]);
    }

    /* ================= UPDATE ================= */

    public function update(Request $request, $id)
    {

        $chat = ChatbotQuestion::find($id);

        if (! $chat) {
            return response()->json([
                'success' => false,
                'message' => 'Question not found',
            ], 404);
        }

        $chat->update([
            'question' => $request->question,
            'answer' => $request->answer,
            'is_active' => $request->is_active ?? true,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Updated successfully',
        ]);

    }

    /* ================= DELETE ================= */

    public function destroy($id)
    {

        $chat = ChatbotQuestion::find($id);

        if (! $chat) {
            return response()->json([
                'success' => false,
                'message' => 'Question not found',
            ], 404);
        }

        $chat->delete();

        return response()->json([
            'success' => true,
            'message' => 'Deleted successfully',
        ]);

    }
}
