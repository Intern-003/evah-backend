<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChatbotQuestion;

class ChatbotController extends Controller
{
    /* ================= GET QUESTIONS ================= */

    public function questions()
    {
        return response()->json([
            'success' => true,
            'questions' => ChatbotQuestion::where('is_active', true)
                ->select('id', 'question')
                ->get(),
        ]);
    }

    /* ================= GET ANSWER ================= */

    public function answer($id)
    {
        $question = ChatbotQuestion::find($id);

        if (! $question) {
            return response()->json([
                'success' => false,
                'message' => 'Question not found',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'answer' => $question->answer,
        ]);
    }
}
