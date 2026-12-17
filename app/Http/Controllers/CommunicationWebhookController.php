<?php

namespace App\Http\Controllers;

use App\Models\CommunicationChannel;
use App\Services\Communications\CommunicationWebhookService;
use Illuminate\Http\Request;

class CommunicationWebhookController extends Controller
{
    public function verifyMeta(Request $request, int $team)
    {
        $channel = CommunicationChannel::where('team_id', $team)->where('channel', 'whatsapp')->first();
        $settings = $channel ? json_decode($channel->secret ?? '{}', true) : null;
        abort_unless($channel && is_array($settings) && filled($settings['verify_token'] ?? null)
            && ($request->query('hub.mode') ?? $request->query('hub_mode')) === 'subscribe'
            && hash_equals($settings['verify_token'], (string) ($request->query('hub.verify_token') ?? $request->query('hub_verify_token'))), 403);

        return response((string) ($request->query('hub.challenge') ?? $request->query('hub_challenge')), 200)->header('Content-Type', 'text/plain');
    }

    public function meta(Request $request, int $team, CommunicationWebhookService $service)
    {
        $channel = CommunicationChannel::where('team_id', $team)->where('channel', 'whatsapp')->first();
        $settings = $channel ? json_decode($channel->secret ?? '{}', true) : null;
        $signature = $request->header('X-Hub-Signature-256', '');
        abort_unless($channel && is_array($settings) && filled($settings['app_secret'] ?? null)
            && hash_equals('sha256='.hash_hmac('sha256', $request->getContent(), $settings['app_secret']), $signature), 403);
        foreach ($request->input('entry', []) as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $value = $change['value'] ?? [];
                if ((string) ($value['metadata']['phone_number_id'] ?? '') !== (string) $channel->sender) {
                    continue;
                }
                foreach ($value['statuses'] ?? [] as $status) {
                    $service->apply($team, 'meta_cloud', (string) ($status['id'] ?? ''),
                        (string) ($status['status'] ?? ''), (string) ($status['timestamp'] ?? ''));
                }
            }
        }

        return response()->json(['received' => true]);
    }
}
