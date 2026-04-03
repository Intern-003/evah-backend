<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChatMessage;
use Illuminate\Http\Request;

class ChatController extends Controller
{
    public function sendMessage(Request $request)
    {
        try {
            $request->validate([
                'message' => 'required|string',
            ]);

            $chat = ChatMessage::create([
                'user_id' => auth()->id(),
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

    public function getUserMessages()
    {
        $messages = ChatMessage::where('user_id', auth()->id())
            ->oldest()
            ->get();

        return response()->json([
            'messages' => $messages,
        ]);
    }

    public function getAllMessages()
    {
        $messages = ChatMessage::with('user')
            ->oldest()
            ->get()
            ->groupBy('user_id')
            ->map(function ($items) {
                return [
                    'user_id' => $items[0]->user_id,
                    'user_name' => $items[0]->user->name ?? 'Unknown',
                    'chats' => $items->map(function ($msg) {
                        return [
                            'id' => $msg->id,
                            'message' => $msg->message,
                            'reply' => $msg->reply,
                            'is_seen' => $msg->is_seen,
                            'created_at' => $msg->created_at,
                        ];
                    })->values(),
                ];
            })
            ->values();

        return response()->json([
            'messages' => $messages,
        ]);
    }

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
