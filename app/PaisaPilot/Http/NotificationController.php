<?php

namespace App\PaisaPilot\Http;

use App\PaisaPilot\Support\Fields;
use App\PaisaPilot\Support\Input;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** In-app notifications, pulled by the phone; nothing is pushed, e-mailed or texted. */
class NotificationController
{
    public function index(Request $request): JsonResponse
    {
        $me = (int) $request->attributes->get('pp_user')->id;
        $limit = min(max(1, (int) $request->query('limit', 50)), 100);
        $rows = DB::table('pp_notifications')->where('user_id', $me)->where('id', '>', max(0, (int) $request->query('after', 0)))
            ->orderByDesc('id')->limit($limit)->get();

        return response()->json(['data' => $rows->reverse()->values()->map(fn ($n) => [
            'id' => (int) $n->id, 'type' => $n->type, 'householdId' => $n->household_id, 'data' => json_decode($n->data),
            'createdAt' => Carbon::parse($n->created_at)->utc()->toIso8601ZuluString(), 'read' => $n->read_at !== null,
        ]), 'meta' => ['unreadCount' => self::unread($me), 'lastId' => (int) DB::table('pp_notifications')->where('user_id', $me)->max('id')]]);
    }

    public function read(Request $request): JsonResponse
    {
        $me = (int) $request->attributes->get('pp_user')->id;
        $upTo = Fields::int(Input::body($request, ['upToId']), 'upToId', 0);
        DB::table('pp_notifications')->where('user_id', $me)->where('id', '<=', $upTo)->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['data' => ['unreadCount' => self::unread($me)]]);
    }

    public static function unread(int $userId): int
    {
        return DB::table('pp_notifications')->where('user_id', $userId)->whereNull('read_at')->count();
    }
}
