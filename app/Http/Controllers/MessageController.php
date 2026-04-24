<?php

namespace App\Http\Controllers;

use App\Models\Message;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class MessageController extends Controller
{
    public function index(Request $request)
    {
        if (!Auth::user()->can('manage-messages')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }

        $companyId = createdBy();

        $query = Conversation::where('company_id', $companyId)
            ->whereJsonContains('participants', auth()->id())
            ->with(['messages' => function ($q) {
                $q->with('sender')->orderBy('created_at', 'asc');
            }, 'case']);

        if ($request->has('search') && !empty($request->search)) {
            $query->where(function ($q) use ($request) {
                $q->where('title', 'like', '%' . $request->search . '%')
                    ->orWhereHas('messages', function ($msgQuery) use ($request) {
                        $msgQuery->where('content', 'like', '%' . $request->search . '%');
                    })
                    ->orWhereExists(function ($subQuery) use ($request) {
                        $subQuery->select(\DB::raw(1))
                            ->from('users')
                            ->whereRaw('JSON_CONTAINS(conversations.participants, CAST(users.id as JSON))')
                            ->where('users.name', 'like', '%' . $request->search . '%');
                    });
            });
        }

        if ($request->has('type') && $request->type !== 'all') {
            $query->where('type', $request->type);
        }

        $conversations = $query->orderBy('last_message_at', 'desc')
            ->paginate($request->per_page ?? 15);

        // Add receiver data and latest message for each conversation
        $defaultAvatar = get_file('/storage/media/avatars/avatar.png');

        $conversations->getCollection()->transform(function ($conversation) use ($defaultAvatar) {
            if ($conversation->type === 'direct') {
                $receiverId = collect($conversation->participants)
                    ->first(fn($id) => $id !== auth()->id());
                if ($receiverId) {
                    $receiver = User::select('id', 'name', 'email', 'type', 'avatar')->find($receiverId);
                    if ($receiver) {
                        $receiver->avatar = check_file($receiver->avatar) ? get_file($receiver->avatar) : $defaultAvatar;
                        $conversation->receiver = $receiver;
                    }
                }
            }
            // Resolve sender avatar for each message
            $conversation->messages->each(function ($message) use ($defaultAvatar) {
                if ($message->sender) {
                    $message->sender->avatar = check_file($message->sender->avatar)
                        ? get_file($message->sender->avatar)
                        : $defaultAvatar;
                }
            });
            // Set latest message for display (last message is latest due to asc order)
            $conversation->latest_message = $conversation->messages->reverse()->take(1)->values()->toArray();
            return $conversation;
        });

        // Get user IDs + emails who already have a direct conversation with auth user
        $existingConversations = Conversation::where('company_id', $companyId)
            ->whereJsonContains('participants', auth()->id())
            ->where('type', 'direct')
            ->get('participants');

        $existingUserIds = $existingConversations
            ->flatMap(fn($c) => collect($c->participants)->filter(fn($id) => $id !== auth()->id()))
            ->unique()->values()->toArray();

        $existingEmails = User::whereIn('id', $existingUserIds)->pluck('email')->toArray();

        // Get users and clients based on role
        $users = collect();
        $clients = collect();

        if (auth()->user()->hasRole('client')) {
            // Client: their case handlers + company owner
            $client = \App\Models\Client::where(function ($q) {
                if (Auth::user()->can('manage-any-clients')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-clients')) {
                    $q->where('created_by', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            })->with('user')->where('email', auth()->user()->email)->first();
            if ($client) {
                $caseUserIds = \App\Models\CaseModel::where('client_id', $client->id)
                    ->with('teamMembers')
                    ->get()
                    ->flatMap(fn($case) => $case->teamMembers->pluck('user_id'))
                    ->push($client->created_by)
                    ->push($companyId)
                    ->unique()->filter()->values()->toArray();

                $users = User::where(function ($q) {
                    if (Auth::user()->can('manage-any-users')) {
                        $q->whereIn('created_by', getCompanyAndUsersId());
                    } elseif (Auth::user()->can('manage-own-users')) {
                        $q->where('created_by', Auth::id());
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                })->whereIn('id', $caseUserIds)
                    ->where('status', 'active')
                    ->where('id', '!=', auth()->id())
                    ->whereNotIn('id', $existingUserIds)
                    ->get(['id', 'name', 'email', 'type', 'avatar']);
            }
        } elseif (auth()->user()->hasRole('company')) {
            // Company: all users and all clients
            $users = User::where(function ($q) {
                if (Auth::user()->can('manage-any-users')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-users')) {
                    $q->where('created_by', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            })->where('status', 'active')
                ->where('id', '!=', auth()->id())
                ->whereNotIn('id', $existingUserIds)
                ->get(['id', 'name', 'email', 'type', 'avatar']);

            $clients = \App\Models\Client::where(function ($q) {
                if (Auth::user()->can('manage-any-clients')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-clients')) {
                    $q->where('created_by', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            })->where('created_by', $companyId)
                ->where('status', 'active')
                ->whereNotIn('email', array_merge($users->pluck('email')->toArray(), $existingEmails))
                ->get(['id', 'name', 'email']);
        } else {
            // Team member: all users + their assigned case clients + company owner
            $users = User::where(function ($q) {
                if (Auth::user()->can('manage-any-users')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-users')) {
                    $q->where('created_by', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            })->where('status', 'active')
                ->where('id', '!=', auth()->id())
                ->where(function ($q) use ($companyId) {
                    $q->where('created_by', $companyId)
                        ->orWhere('id', $companyId);
                })
                ->whereNotIn('id', $existingUserIds)
                ->get(['id', 'name', 'email', 'type', 'avatar']);

            $clients = \App\Models\Client::where(function ($q) {
                if (Auth::user()->can('manage-any-clients')) {
                    $q->whereIn('created_by', getCompanyAndUsersId());
                } elseif (Auth::user()->can('manage-own-clients')) {
                    $q->where('created_by', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            })->whereHas('cases.teamMembers', function ($q) {
                    $q->where('user_id', auth()->id());
                })
                ->where('status', 'active')
                ->whereNotIn('email', array_merge($users->pluck('email')->toArray(), $existingEmails))
                ->get(['id', 'name', 'email', 'user_id']);
        }

        // Format and combine
        $users = $users->map(fn($u) => [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'type' => $u->type ?? 'user'
        ]);

        $clients = $clients->map(fn($c) => [
            'id' => $c->user_id,
            'name' => $c->name,
            'email' => $c->email,
            'type' => 'client'
        ]);

        $users = $users->concat($clients)->unique('email')->sortBy('name')->values();

        return Inertia::render('communication/messages/index', [
            'conversations' => $conversations,
            'users' => $users,
            'filters' => $request->all(['search', 'type', 'per_page']),
        ]);
    }

    public function show(Request $request, $conversationId)
    {
        if (!Auth::user()->can('manage-messages')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
        $conversation = Conversation::with(['case'])
            ->where('id', $conversationId)
            ->first();

        if (!$conversation) {
            return redirect()->route('messages.index')->with('error', 'Conversation not found.');
        }

        $messages = Message::with(['sender'])
            ->where('conversation_id', $conversationId)
            ->orderBy('created_at', 'asc')
            ->paginate($request->per_page ?? 50);

        // Mark messages as read
        Message::where('conversation_id', $conversationId)
            ->where('recipient_id', auth()->id())
            ->where('is_read', false)
            ->update(['is_read' => true, 'read_at' => now()]);

        return Inertia::render('communication/messages/show', [
            'conversation' => $conversation,
            'messages' => $messages,
            'filters' => $request->all(['per_page']),
        ]);
    }

    public function store(Request $request)
    {
        if (!Auth::user()->can('send-messages')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
        try {
            $validated = $request->validate([
                'recipient_id' => 'required_without:conversation_id|integer',
                'conversation_id' => 'required_without:recipient_id|exists:conversations,id',
                'subject' => 'nullable|string|max:255',
                'content' => 'required|string',
                'priority' => 'nullable|in:low,normal,high,urgent',
                'case_id' => 'nullable|exists:cases,id'
            ]);

            $companyId = createdBy() ?: auth()->user()->created_by ?: auth()->id();

            $validated['company_id'] = $companyId;
            $validated['sender_id'] = auth()->id();
            $validated['message_type'] = 'direct';
            $validated['priority'] = $validated['priority'] ?? 'normal';
            $validated['created_by'] = $companyId;

            // Create or find conversation
            if (!isset($validated['conversation_id'])) {
                $conversation = Conversation::create([
                    'company_id' => $companyId,
                    'type' => 'direct',
                    'participants' => [auth()->id(), (int)$validated['recipient_id']],
                    'case_id' => $validated['case_id'] ?? null,
                    'last_message_at' => now(),
                    'created_by' => $companyId
                ]);
                $validated['conversation_id'] = $conversation->id;
            } else {
                $conversation = Conversation::find($validated['conversation_id']);
                $conversation->update(['last_message_at' => now()]);

                // Set recipient_id from conversation participants
                $recipientId = collect($conversation->participants)
                    ->first(fn($id) => $id !== auth()->id());
                $validated['recipient_id'] = $recipientId;
            }

            Message::create($validated);

            return redirect()->back()->with('success', 'Message sent successfully.');
        } catch (\Exception $e) {
            \Log::error('Message creation failed: ' . $e->getMessage());
            return redirect()->back()->with('error', 'Failed to send message: ' . $e->getMessage());
        }
    }

    public function getUnreadCount()
    {
        $count = Message::where('recipient_id', auth()->id())
            ->where('is_read', false)
            ->count();

        return response()->json(['count' => $count]);
    }

    public function getRecentMessages()
    {
        $messages = Message::with(['sender', 'conversation'])
            ->where('recipient_id', auth()->id())
            ->where('is_read', false)
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get();

        return response()->json(['messages' => $messages]);
    }

    public function getUserDetails($userId)
    {
        $user = User::with(['roles', 'creator'])->findOrFail($userId);
        $user->avatar = check_file($user->avatar) ? get_file($user->avatar) : get_file('/storage/media/avatars/avatar.png');

        // Get client data if user is a client
        $client = null;
        if ($user->type === 'client') {
            $client = \App\Models\Client::where('email', $user->email)->first();
        }

        // Get cases related to this user
        $cases = collect();
        if ($client) {
            $cases = \App\Models\CaseModel::where('client_id', $client->id)
                ->with(['caseStatus', 'caseType'])
                ->get();
        } elseif ($user->hasRole('team_member')) {
            $cases = \App\Models\CaseModel::whereHas('teamMembers', function ($q) use ($user) {
                $q->where('user_id', $user->id);
            })->with(['caseStatus', 'caseType'])->get();
        }

        return response()->json([
            'user' => array_merge($user->toArray(), [
                'client' => $client,
                'cases' => $cases
            ])
        ]);
    }

    public function destroy($conversationId)
    {
        if (!Auth::user()->can('delete-messages')) {
            return redirect()->back()->with('error', __('Permission Denied.'));
        }
        try {
            $conversation = Conversation::where('id', $conversationId)
                ->first();

            if (!$conversation) {
                return redirect()->back()->with('error', 'Conversation not found.');
            }

            // Delete all messages in the conversation
            Message::where('conversation_id', $conversationId)->delete();

            // Delete the conversation
            $conversation->delete();

            return redirect()->back()->with('success', 'Conversation deleted successfully.');
        } catch (\Exception $e) {
            \Log::error('Conversation deletion failed: ' . $e->getMessage());
            return redirect()->back()->with('error', 'Failed to delete conversation.');
        }
    }
}
