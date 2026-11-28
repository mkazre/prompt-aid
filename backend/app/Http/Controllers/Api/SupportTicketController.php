<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Models\SupportTicketReply;
use App\Services\Support\SupportTicketService;
use App\Support\SupportSettings;
use Illuminate\Http\Request;

/** Help & support tickets for the app ("Help & support" screen), any role. */
class SupportTicketController extends Controller
{
    public function meta()
    {
        return response()->json(['data' => [
            'enabled' => SupportSettings::bool('support_tickets_enabled'),
            'intro' => SupportSettings::str('support_intro'),
            'response_note' => SupportSettings::str('support_response_note'),
            'categories' => collect(SupportTicket::CATEGORIES)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
            'max_attachment_kb' => SupportTicketReply::ATTACHMENT_MAX_KB,
            'attachment_types' => explode(',', SupportTicketReply::ATTACHMENT_MIMES),
        ]]);
    }

    public function index(Request $request)
    {
        $tickets = SupportTicket::query()
            ->where('user_id', $request->user()->id)
            ->orderByRaw("CASE WHEN status = 'awaiting_reply' THEN 0 WHEN status = 'open' THEN 1 ELSE 2 END")
            ->orderByDesc('last_reply_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        return response()->json(['data' => $tickets->map(fn (SupportTicket $t) => $t->toApiArray())->values()]);
    }

    public function store(Request $request, SupportTicketService $service)
    {
        abort_unless(SupportSettings::bool('support_tickets_enabled'), 403, 'Support tickets are switched off right now.');

        $data = $request->validate([
            'subject' => ['required', 'string', 'max:150'],
            'category' => ['required', 'in:'.implode(',', array_keys(SupportTicket::CATEGORIES))],
            'message' => ['required', 'string', 'max:5000'],
            'attachment' => ['nullable', 'file', 'mimes:'.SupportTicketReply::ATTACHMENT_MIMES, 'max:'.SupportTicketReply::ATTACHMENT_MAX_KB],
            // Opened from a shuttle trip ("Get help" / "I left something behind").
            'ride_id' => ['nullable', 'integer'],
            'ride_issue' => ['nullable', 'in:help,lost_item'],
        ]);

        $ride = null;
        if (! empty($data['ride_id'])) {
            $patientId = $request->user()->patientProfile?->id;
            $ride = $patientId ? \App\Models\Ride::query()->with('driver.user')->where('patient_profile_id', $patientId)->find((int) $data['ride_id']) : null;
            abort_unless($ride, 404, 'Trip not found.');
            // Trip facts from the server (not the client) so support sees the real trip.
            $data['category'] = 'shuttle';
            $data['message'] = rtrim($data['message'])."\n\n— Trip {$ride->ride_ref} · ".($ride->created_at?->timezone('Africa/Johannesburg')->format('D j M Y H:i') ?? '')
                ."\nFrom: {$ride->pickup_address}\nTo: {$ride->dropoff_address}"
                .($ride->driver?->user ? "\nDriver: {$ride->driver->user->name}".($ride->driver->vehicle_plate_no ? " ({$ride->driver->vehicle_plate_no})" : '') : '');
        }
        unset($data['ride_id'], $data['ride_issue']);

        $ticket = $service->open($request->user(), $data, $request->file('attachment'));

        // Lost item: let the driver know straight away (support follows up on the ticket).
        if ($ride && $request->input('ride_issue') === 'lost_item' && $ride->driver?->user) {
            try {
                app(\App\Contracts\NotificationDispatcherInterface::class)->push(
                    $ride->driver->user,
                    'Item left in your vehicle?',
                    "A patient may have left something in your vehicle on trip {$ride->ride_ref}. Please check, and support will contact you.",
                    ['type' => 'ride', 'data' => ['route' => 'driver_trip', 'params' => ['ride_id' => $ride->id]]],
                );
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return response()->json(['data' => $ticket->load('replies.user')->toApiArray(true)], 201);
    }

    public function show(Request $request, SupportTicket $ticket)
    {
        $this->authorizeOwner($request, $ticket);

        return response()->json(['data' => $ticket->load('replies.user')->toApiArray(true)]);
    }

    public function reply(Request $request, SupportTicket $ticket, SupportTicketService $service)
    {
        $this->authorizeOwner($request, $ticket);
        abort_if($ticket->isClosed(), 422, 'This ticket is closed. Please open a new one.');

        $data = $request->validate([
            'message' => ['required', 'string', 'max:5000'],
            'attachment' => ['nullable', 'file', 'mimes:'.SupportTicketReply::ATTACHMENT_MIMES, 'max:'.SupportTicketReply::ATTACHMENT_MAX_KB],
        ]);

        $service->userReply($ticket, $request->user(), $data['message'], $request->file('attachment'));

        return response()->json(['data' => $ticket->fresh()->load('replies.user')->toApiArray(true)]);
    }

    public function status(Request $request, SupportTicket $ticket, SupportTicketService $service)
    {
        $this->authorizeOwner($request, $ticket);
        abort_if($ticket->isClosed(), 422, 'This ticket is closed.');

        $data = $request->validate(['status' => ['required', 'in:resolved,open']]);
        $service->userSetStatus($ticket, $data['status']);

        return response()->json(['data' => $ticket->fresh()->load('replies.user')->toApiArray(true)]);
    }

    protected function authorizeOwner(Request $request, SupportTicket $ticket): void
    {
        abort_unless((int) $ticket->user_id === (int) $request->user()->id, 404);
    }
}
