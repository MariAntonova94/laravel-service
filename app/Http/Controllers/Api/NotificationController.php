<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Domain\Notifications\Services\CreateNotificationService;
use App\Http\Controllers\Controller;
use App\Http\Requests\NotificationHistoryRequest;
use App\Http\Requests\StoreNotificationRequest;
use App\Http\Resources\NotificationResource;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

final class NotificationController extends Controller
{
    public function store(
        StoreNotificationRequest $request,
        CreateNotificationService $service,
    ): JsonResponse {
        $user = User::query()->findOrFail($request->userId());

        $notification = $service->create(
            $user,
            $request->message(),
            $request->channel(),
        );

        return response()->json([
            'data' => (new NotificationResource($notification))->resolve($request),
        ], Response::HTTP_ACCEPTED);
    }

    public function show(Notification $notification): NotificationResource
    {
        return new NotificationResource($notification);
    }

    public function index(
        User $user,
        NotificationHistoryRequest $request,
    ): AnonymousResourceCollection {
        $query = $user->notifications()->latest();

        if ($request->status() !== null) {
            $query->where('status', $request->status()->value);
        }

        if ($request->channel() !== null) {
            $query->where('channel', $request->channel());
        }

        return NotificationResource::collection(
            $query->paginate($request->perPage())->withQueryString()
        );
    }
}
