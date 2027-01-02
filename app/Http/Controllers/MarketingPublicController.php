<?php

namespace App\Http\Controllers;

use App\Models\MarketingAttachment;
use App\Models\MarketingRecipient;
use App\Models\MarketingSuppression;
use App\Services\MarketingContactService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Addresses that work without signing in: campaign files for the WhatsApp service, and opting out. */
class MarketingPublicController extends Controller
{
    private const PUBLIC_DAYS_AFTER_SENDING = 7;

    public function media(string $token, string $name): StreamedResponse
    {
        $file = MarketingAttachment::query()->with('campaign')->where('token', $token)->firstOrFail();
        $campaign = $file->campaign;
        $public = $campaign->channel === 'whatsapp' && ($campaign->isLive() || $campaign->completed_at?->gt(now()->subDays(self::PUBLIC_DAYS_AFTER_SENDING)));
        abort_unless(($public || Gate::allows('marketing.view')) && Storage::disk('local')->exists($file->path), 404);
        $headers = ['Content-Type' => $file->mime, 'Cache-Control' => 'private, max-age=300', 'X-Robots-Tag' => 'noindex'];

        return str_starts_with($file->mime, 'image/')
            ? Storage::disk('local')->response($file->path, $file->name, $headers)
            : Storage::disk('local')->download($file->path, $file->name, $headers);
    }

    public function showUnsubscribe(string $token): View
    {
        $recipient = $this->recipient($token);

        return view('marketing.unsubscribe', [
            'channel' => $recipient->campaign->channel, 'address' => $recipient->address,
            'done' => MarketingSuppression::query()->where('channel', $recipient->campaign->channel)->where('address', $recipient->address)->exists(),
        ]);
    }

    /** Needs a button press, because mail scanners open every link. */
    public function unsubscribe(string $token, MarketingContactService $contacts): RedirectResponse
    {
        $recipient = $this->recipient($token);
        $contacts->suppress($recipient->campaign->channel, $recipient->address, 'Used the unsubscribe link in '.$recipient->campaign->code.'.');

        return redirect()->route('marketing.unsubscribe', $token);
    }

    private function recipient(string $token): MarketingRecipient
    {
        return MarketingRecipient::query()->with('campaign')->where('token', $token)->firstOrFail();
    }
}
