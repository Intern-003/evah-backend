<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChatMessage;
use Illuminate\Http\Request;

class ChatController extends Controller
{
    // 🔥 USER SEND MESSAGE
    public function sendMessage(Request $request)
    {
        try {
            $request->validate([
                'message' => 'required|string',
            ]);

            $chat = ChatMessage::create([
                'user_id' => auth()->id(), // 🔥 safe fallback
                'message' => $request->message,
            ]);

            return response()->json([
                'success' => true,
                'data' => $chat,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    // 🔥 USER GET HIS CHAT
    public function getUserMessages()
    {
        $messages = ChatMessage::where('user_id', auth()->id())
            ->latest()
            ->get();

        return response()->json([
            'messages' => $messages,
        ]);
    }

    // 🔥 ADMIN GET ALL MESSAGES
    public function getAllMessages()
    {
        $messages = ChatMessage::latest()->get();

        return response()->json([
            'messages' => $messages,
        ]);
    }

    // 🔥 ADMIN REPLY
    public function replyMessage(Request $request, $id)
    {
        $request->validate([
            'reply' => 'required|string',
        ]);

        $chat = ChatMessage::findOrFail($id);

        $chat->update([
            'reply' => $request->reply,
            'is_seen' => true,
        ]);

        return response()->json([
            'success' => true,
            'data' => $chat,
        ]);
    }
}
