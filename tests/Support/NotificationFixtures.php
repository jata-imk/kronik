<?php

function notificationTemplateQa(array $data = [], string $state = 'active'): App\Models\NotificationTemplate
{
    $data = array_replace(['key' => 'qa-'.str()->uuid(), 'name' => 'Plantilla QA', 'event_type' => 'payment_received',
        'channel' => 'sms', 'format' => 'text', 'body' => 'Hola {nombre}, registramos tu pago.', 'subject' => 'Pago recibido'], $data);
    $template = App\Models\NotificationTemplate::create(Illuminate\Support\Arr::only($data, ['key', 'name', 'event_type', 'channel']));
    $template->versions()->create([...app(App\Services\Communications\NotificationContent::class)->content($data['channel'], $data),
        'state' => $state, 'number' => 1, 'created_by' => $data['created_by'] ?? null]);

    return $template;
}

function communicationRuleQa(array $data): App\Models\CommunicationRule
{
    if ($data['channel'] !== 'whatsapp') {
        $data['notification_template_id'] = notificationTemplateQa($data)->id;
    }

    return App\Models\CommunicationRule::create($data);
}

function communicationReadyPayment($test): array
{
    [$actor, $credit, $data] = creditoPagableQa($test);
    $data['previa_hash'] = $test->postJson(route('creditos.pagos.preview', $credit), $data)->assertOk()->json('previa_hash');
    $test->post(route('creditos.pagos.store', $credit), $data)->assertSessionHasNoErrors();
    $event = App\Models\CommunicationEvent::where('event_type', 'payment_received')->sole();
    $credit->cliente->update(['email' => 'acreditada@example.test']);
    config(['mail.from.address' => 'avisos@example.test']);
    App\Models\CommunicationChannel::create(['team_id' => $credit->team_id, 'channel' => 'email', 'provider' => 'smtp',
        'eligibility' => 'approved', 'eligibility_reference' => 'QA-1', 'enabled' => true]);
    communicationRuleQa(['team_id' => $credit->team_id, 'event_type' => 'payment_received', 'channel' => 'email',
        'enabled' => true, 'timezone' => 'America/Mexico_City', 'window_start' => '09:00:00', 'window_end' => '20:00:00',
        'daily_limit' => 1, 'subject' => 'Pago recibido', 'body' => 'Hola {nombre}, registramos tu pago.', 'template_version' => 1]);

    return [$actor, $credit, $event];
}
