<?php

use App\Jobs\SendCommunicationDelivery;
use App\Mail\CommunicationMail;
use App\Models\Activity;
use App\Models\CommunicationChannel;
use App\Models\CommunicationDelivery;
use App\Models\EmpresaConfiguracion;
use App\Models\User;
use App\Services\Communications\CommunicationChannelService;
use App\Services\Communications\CommunicationChannelStatusService;
use App\Services\Communications\CommunicationOrchestrator;
use App\Services\Communications\EmailConfiguration;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->withoutVite());

test('el paso 1 de Correo queda listo automáticamente cuando el transporte y MAIL_FROM_ADDRESS son válidos', function () {
    $actor = actingAsSuperAdmin();
    config([
        'mail.default' => 'smtp',
        'mail.from.address' => 'notificaciones@financiera.test',
        'mail.from.name' => 'Kronik Institucional',
    ]);

    $this->actingAs($actor)->get(route('comunicaciones.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('emailConfiguration.configured', true)
            ->where('emailConfiguration.service', true)
            ->where('emailConfiguration.sender', true)
            ->where('emailConfiguration.default_from_name', 'Kronik Institucional')
            ->missing('emailConfiguration.from_address')
            ->where('channelStates.0.channel', 'email')
            ->where('channelStates.0.configured', true)
            ->where('channelStates.0.current_step', 'approval')
            ->where('channelStates.0.steps.0.key', 'connection')
            ->where('channelStates.0.steps.0.status', 'completed')
            ->where('channelStates.0.steps.0.detail', 'Servicio listo')
            ->where('channelStates.0.steps.1.current', true));

    expect(CommunicationChannel::count())->toBe(0);
});

test('el paso 1 de Correo queda bloqueado si falta transporte o si MAIL_FROM_ADDRESS es inválido o placeholder', function (string $mailer, ?string $fromAddress, string $expectedBlocker) {
    $actor = actingAsSuperAdmin();
    config([
        'mail.default' => $mailer,
        'mail.from.address' => $fromAddress,
    ]);

    $state = app(CommunicationChannelStatusService::class)->forTeam($actor->current_team_id)[0];

    expect($state['configured'])->toBeFalse()
        ->and($state['current_step'])->toBe('connection')
        ->and($state['steps'][0]['status'])->toBe('blocked')
        ->and($state['steps'][0]['current'])->toBeTrue()
        ->and($state['blockers'])->toContain($expectedBlocker)
        ->and(mb_strtolower(json_encode($state, JSON_UNESCAPED_UNICODE)))
        ->not->toContain('mail_from', 'smtp', 'entorno', 'responsable', 'técnic');
})->with([
    'transporte local' => ['log', 'avisos@financiera.test', 'Falta conectar el servicio de correo.'],
    'dirección vacía' => ['smtp', '', 'Falta configurar una dirección de envío válida para el correo.'],
    'dirección placeholder de Laravel' => ['smtp', 'hello@example.com', 'Falta configurar una dirección de envío válida para el correo.'],
    'dirección placeholder en mayúsculas' => ['smtp', 'HELLO@EXAMPLE.COM', 'Falta configurar una dirección de envío válida para el correo.'],
    'dirección malformada' => ['smtp', 'correo-invalido', 'Falta configurar una dirección de envío válida para el correo.'],
]);

test('el nombre visible del remitente sigue la cadena de respaldo canal → empresa → MAIL_FROM_NAME → APP_NAME', function () {
    $actor = actingAsSuperAdmin();
    config([
        'app.name' => 'Kronik App',
        'mail.from.name' => 'Example',
        'mail.from.address' => 'avisos@financiera.test',
    ]);
    $service = app(EmailConfiguration::class);

    // 1. Sin empresa ni MAIL_FROM_NAME real → APP_NAME
    expect($service->resolveFromName())->toBe('Kronik App');

    // 2. MAIL_FROM_NAME solo espacios cae a APP_NAME; nombre real se usa
    config(['mail.from.name' => '   ']);
    expect($service->resolveFromName())->toBe('Kronik App');
    config(['mail.from.name' => 'Soporte Kronik']);
    expect($service->resolveFromName())->toBe('Soporte Kronik');

    // 3. Empresa con razón social (sin nombre comercial)
    $empresa = EmpresaConfiguracion::updateOrCreate(
        ['singleton_key' => 'default'],
        ['razon_social' => 'Financiera Aurora S.A. de C.V.', 'nombre_comercial' => null, 'estatus' => 'activa'],
    );
    expect($service->resolveFromName())->toBe('Financiera Aurora S.A. de C.V.');

    // 4. Empresa con nombre comercial tiene prioridad sobre razón social
    $empresa->update(['nombre_comercial' => 'Financiera Aurora']);
    expect($service->resolveFromName())->toBe('Financiera Aurora');

    // 5. Nombre visible del canal del equipo tiene la máxima prioridad
    $channel = CommunicationChannel::create([
        'team_id' => $actor->current_team_id,
        'channel' => 'email',
        'provider' => 'smtp',
        'from_name' => 'Cobranza Aurora',
        'reply_to' => 'atencion@gmail.com',
        'eligibility' => 'approved',
        'eligibility_reference' => 'QA-1',
        'enabled' => false,
    ]);
    expect($service->resolveFromName($channel))->toBe('Cobranza Aurora');

    // 6. Al limpiar from_name vuelve automáticamente al nombre comercial de la empresa
    $channel->update(['from_name' => null]);
    expect($service->resolveFromName($channel->fresh()))->toBe('Financiera Aurora');
});

test('CommunicationMail y las pruebas de correo usan siempre MAIL_FROM_ADDRESS, nombre visible y Reply-To opcional en cabeceras MIME', function () {
    $actor = actingAsSuperAdmin();
    config([
        'mail.default' => 'array',
        'mail.from.address' => 'avisos@dominio-verificado.test',
        'mail.from.name' => 'Kronik QA',
    ]);
    EmpresaConfiguracion::updateOrCreate(
        ['singleton_key' => 'default'],
        ['razon_social' => 'Crédito & Unión S.A.', 'nombre_comercial' => 'Crédito & Unión', 'estatus' => 'activa'],
    );

    // 1. Prueba de MIME real con texto y HTML + nombre Unicode + Reply-To Gmail
    Mail::mailer('array')->to('cliente@example.test')->send(new CommunicationMail(
        'Confirmación de pago',
        '<h2>Hola María</h2><p>Pago registrado.</p>',
        'avisos@dominio-verificado.test',
        'html',
        'Crédito & Unión',
        'atencion.clientes@gmail.com',
    ));
    $htmlMime = Mail::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
    expect($htmlMime->getFrom()[0]->getAddress())->toBe('avisos@dominio-verificado.test')
        ->and($htmlMime->getFrom()[0]->getName())->toBe('Crédito & Unión')
        ->and($htmlMime->getReplyTo())->toHaveCount(1)
        ->and($htmlMime->getReplyTo()[0]->getAddress())->toBe('atencion.clientes@gmail.com')
        ->and($htmlMime->getHtmlBody())->toContain('Hola María');

    // 2. Sin Reply-To no agrega cabecera Reply-To
    Mail::mailer('array')->to('cliente@example.test')->send(new CommunicationMail(
        'Recordatorio',
        'Hola María',
        'avisos@dominio-verificado.test',
        'text',
        'Crédito & Unión',
        null,
    ));
    $textMime = Mail::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
    expect($textMime->getFrom()[0]->getAddress())->toBe('avisos@dominio-verificado.test')
        ->and($textMime->getFrom()[0]->getName())->toBe('Crédito & Unión')
        ->and($textMime->getReplyTo())->toBe([]);

    // 3. Prueba controlada desde controlador usa MAIL_FROM_ADDRESS (nunca sender) + from_name + reply_to
    config([
        'mail.default' => 'smtp',
        'comunicaciones.controlled_tests_enabled' => true,
        'comunicaciones.send_enabled' => false,
        'comunicaciones.test_recipient' => 'qa.destino@example.test',
    ]);
    $channel = CommunicationChannel::create([
        'team_id' => $actor->current_team_id,
        'channel' => 'email',
        'provider' => 'smtp',
        'sender' => 'antiguo.no.usar@gmail.com',
        'from_name' => 'Atención Crédito Unión',
        'reply_to' => 'respuestas.equipo@gmail.com',
        'eligibility' => 'approved',
        'eligibility_reference' => 'QA-ZEPTO',
        'enabled' => true,
    ]);

    Mail::fake();
    $this->actingAs($actor)->post(route('comunicaciones.test'), [
        'channel' => 'email',
        'recipient' => 'qa.destino@example.test',
    ])->assertSessionHasNoErrors()
        ->assertSessionHas('communication_notice_severity', 'success');

    Mail::assertSent(CommunicationMail::class, function (CommunicationMail $mail) {
        return $mail->hasFrom('avisos@dominio-verificado.test', 'Atención Crédito Unión')
            && $mail->hasReplyTo('respuestas.equipo@gmail.com')
            && $mail->sender === 'avisos@dominio-verificado.test';
    });

    $activity = Activity::where('event', 'communication.test_sent')->sole();
    expect($activity->team_id)->toBe($actor->current_team_id)
        ->and($activity->subject->is($channel))->toBeTrue()
        ->and($activity->properties->toJson())
        ->not->toContain('qa.destino@example.test', 'respuestas.equipo@gmail.com', 'avisos@dominio-verificado.test', 'Atención Crédito Unión');
});

test('el envío real vía orquestador usa MAIL_FROM_ADDRESS con respaldo de empresa y se detiene si falta MAIL_FROM_ADDRESS', function () {
    [$actor, $credit] = communicationReadyPayment($this);
    EmpresaConfiguracion::updateOrCreate(
        ['singleton_key' => 'default'],
        ['razon_social' => 'Financiera Norte S.A.', 'nombre_comercial' => 'Financiera Norte', 'estatus' => 'activa'],
    );
    CommunicationChannel::where('team_id', $credit->team_id)->where('channel', 'email')->update([
        'sender' => 'heredado@gmail.com',
        'from_name' => null,
        'reply_to' => 'cobranza.norte@gmail.com',
    ]);

    $service = app(CommunicationOrchestrator::class);
    $service->grantConsent($credit->cliente, $credit->team_id, [
        'channel' => 'email',
        'purpose' => 'operational',
        'source' => 'QA',
        'evidence_reference' => 'EVID-EMAIL',
    ], $actor);
    expect($service->prepare())->toBe(1);
    config(['comunicaciones.send_enabled' => true, 'mail.from.address' => 'hello@example.com']);
    expect($service->process())->toBe(1);
    $delivery = CommunicationDelivery::sole();

    Mail::fake();
    // Con placeholder hello@example.com no intenta ni transiciona a sending
    (new SendCommunicationDelivery($delivery->id))->handle($service);
    Mail::assertNothingSent();
    expect($delivery->fresh()->status)->toBe('queued');

    // Con MAIL_FROM_ADDRESS válido envía con From institucional, nombre comercial y Reply-To Gmail
    config(['mail.from.address' => 'avisos@financieraverificada.test']);
    (new SendCommunicationDelivery($delivery->id))->handle($service);
    Mail::assertSent(CommunicationMail::class, function (CommunicationMail $mail) {
        return $mail->hasFrom('avisos@financieraverificada.test', 'Financiera Norte')
            && $mail->hasReplyTo('cobranza.norte@gmail.com');
    });
    expect($delivery->fresh()->status)->toBe('accepted');
});

test('la configuración de Correo valida en español, rechaza sender/secret, guarda campos opcionales y audita sin valores sensibles', function () {
    $actor = actingAsSuperAdmin();
    $this->actingAs($actor);

    // Rechaza sender y secret en email (mensajes claros en español, sin validation.*)
    $this->put(route('comunicaciones.channels.update'), [
        'channel' => 'email',
        'sender' => 'no-permitido@gmail.com',
        'secret' => 'secreto-smtp-prohibido',
        'eligibility' => 'testing',
    ])->assertSessionHasErrors([
        'sender' => 'La dirección de envío de correo se configura fuera de este formulario.',
        'secret' => 'La conexión del servicio de correo no se modifica desde este formulario.',
    ]);

    // Rechaza reply_to inválido, saltos de línea y caracteres de control Unicode/ASCII en from_name
    $invalid = $this->put(route('comunicaciones.channels.update'), [
        'channel' => 'email',
        'from_name' => "Nombre\r\nBcc: atacante@example.test",
        'reply_to' => 'no-es-correo',
        'eligibility' => 'testing',
    ]);
    $invalid->assertSessionHasErrors([
        'from_name' => 'El nombre visible del remitente no puede contener saltos de línea ni caracteres de control.',
        'reply_to' => 'Indica un correo para respuestas válido o deja el campo vacío.',
    ]);
    expect(json_encode(session('errors')->toArray()))->not->toContain('validation.');

    $this->put(route('comunicaciones.channels.update'), [
        'channel' => 'email',
        'from_name' => "Nombre\x00oculto",
        'eligibility' => 'testing',
    ])->assertSessionHasErrors('from_name');

    $this->put(route('comunicaciones.channels.update'), [
        'channel' => 'email',
        'from_name' => "Nombre\u{2028}separado",
        'eligibility' => 'testing',
    ])->assertSessionHasErrors('from_name');

    // Rechaza longitudes excesivas sin exponer claves validation.*
    $tooLong = $this->put(route('comunicaciones.channels.update'), [
        'channel' => 'email',
        'from_name' => str_repeat('a', 121),
        'reply_to' => str_repeat('a', 245).'@example.test',
        'eligibility' => 'testing',
    ]);
    $tooLong->assertSessionHasErrors(['from_name', 'reply_to']);
    expect(json_encode(session('errors')->toArray()))->not->toContain('validation.');

    // Rechaza from_name y reply_to en SMS y WhatsApp
    $this->put(route('comunicaciones.channels.update'), [
        'channel' => 'sms',
        'from_name' => 'No aplica',
        'reply_to' => 'no@aplica.test',
        'eligibility' => 'testing',
    ])->assertSessionHasErrors([
        'from_name' => 'El nombre visible del remitente solo aplica al canal de correo.',
        'reply_to' => 'El correo para respuestas solo aplica al canal de correo.',
    ]);

    // Permite guardar Correo con ambos campos opcionales y sin SMTP todavía (deshabilitado)
    config(['mail.default' => 'log', 'mail.from.address' => 'hello@example.com']);
    $this->put(route('comunicaciones.channels.update'), [
        'channel' => 'email',
        'from_name' => '  Financiera Kronik  ',
        'reply_to' => '  Atencion.Cliente@Gmail.COM  ',
        'eligibility' => 'approved',
        'eligibility_reference' => 'ACTA-2026-12',
    ])->assertSessionHasNoErrors();

    $channel = CommunicationChannel::where('team_id', $actor->current_team_id)->where('channel', 'email')->sole();
    expect($channel->sender)->toBeNull()
        ->and($channel->from_name)->toBe('Financiera Kronik')
        ->and($channel->reply_to)->toBe('atencion.cliente@gmail.com')
        ->and($channel->enabled)->toBeFalse();

    // No permite activar Correo sin transporte ni MAIL_FROM_ADDRESS válidos
    $this->patch(route('comunicaciones.channels.enabled'), [
        'team_id' => $actor->current_team_id,
        'channel' => 'email',
        'enabled' => true,
    ])->assertSessionHasErrors([
        'channel' => 'Completa la conexión y la dirección de envío del servicio de correo antes de activar el canal.',
    ]);
    expect($channel->fresh()->enabled)->toBeFalse();

    // Con SMTP y MAIL_FROM_ADDRESS configurados permite activar y limpiar ambos campos opcionales
    config(['mail.default' => 'smtp', 'mail.from.address' => 'avisos@financiera.test']);
    $this->patch(route('comunicaciones.channels.enabled'), [
        'team_id' => $actor->current_team_id,
        'channel' => 'email',
        'enabled' => true,
    ])->assertSessionHasNoErrors();
    expect($channel->fresh()->enabled)->toBeTrue();

    $this->put(route('comunicaciones.channels.update'), [
        'channel' => 'email',
        'from_name' => '   ',
        'reply_to' => '',
        'eligibility' => 'approved',
        'eligibility_reference' => 'ACTA-2026-12',
    ])->assertSessionHasNoErrors();
    expect($channel->fresh()->from_name)->toBeNull()
        ->and($channel->fresh()->reply_to)->toBeNull()
        ->and($channel->fresh()->enabled)->toBeTrue();

    // Guardar exactamente los mismos valores no genera auditoría duplicada sin cambios
    $this->put(route('comunicaciones.channels.update'), [
        'channel' => 'email',
        'from_name' => '',
        'reply_to' => '',
        'eligibility' => 'approved',
        'eligibility_reference' => 'ACTA-2026-12',
    ])->assertSessionHasNoErrors();

    // Auditoría: registra changed_fields pero nunca valores de correo, nombre o secretos
    $activities = Activity::where('event', 'communication.channel_configured')->get();
    expect($activities)->toHaveCount(3);
    expect($activities->first()->properties->get('changed_fields'))->toContain('from_name', 'reply_to');
    expect($activities->pluck('properties')->toJson())
        ->not->toContain('Financiera Kronik', 'atencion.cliente@gmail.com', 'avisos@financiera.test', 'secreto-smtp-prohibido');
});

test('CommunicationChannelService valida en profundidad llamadas directas fuera del FormRequest', function () {
    $actor = actingAsSuperAdmin();
    $service = app(CommunicationChannelService::class);

    expect(fn () => $service->configure([
        'channel' => 'email',
        'reply_to' => str_repeat('a', 245).'@example.test',
        'eligibility' => 'testing',
    ], $actor))->toThrow(ValidationException::class);

    expect(fn () => $service->configure([
        'channel' => 'email',
        'from_name' => ['no-es-texto'],
        'eligibility' => 'testing',
    ], $actor))->toThrow(ValidationException::class);

    expect(fn () => $service->configure([
        'channel' => 'sms',
        'sender' => 'Kronik',
        'eligibility' => 'testing',
    ], $actor))->toThrow(ValidationException::class);

    expect(fn () => $service->configure([
        'channel' => 'whatsapp',
        'sender' => '123456',
        'from_name' => 'No permitido',
        'eligibility' => 'testing',
    ], $actor))->toThrow(ValidationException::class);
});

test('la lectura en modo solo consulta muestra from_name y reply_to sin exponer sender ni permitir mutaciones', function () {
    $admin = actingAsSuperAdmin();
    $reader = User::factory()->withPersonalTeam()->create(['current_sucursal_id' => $admin->current_sucursal_id]);
    grantTeamPermissions($reader, $reader->currentTeam, ['read comunicaciones']);

    CommunicationChannel::create([
        'team_id' => $reader->current_team_id,
        'channel' => 'email',
        'provider' => 'smtp',
        'sender' => 'residuo@legacy.test',
        'from_name' => 'Equipo Lectura',
        'reply_to' => 'soporte@gmail.com',
        'eligibility' => 'approved',
        'eligibility_reference' => 'REF-RO',
        'enabled' => false,
    ]);

    $response = $this->actingAs($reader)->get(route('comunicaciones.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('canManage', false)
            ->where('canTest', false)
            ->where('channels.0.channel', 'email')
            ->where('channels.0.from_name', 'Equipo Lectura')
            ->where('channels.0.reply_to', 'soporte@gmail.com')
            ->missing('channels.0.sender'));

    expect($response->getContent())->not->toContain('residuo@legacy.test');

    $this->actingAs($reader)->put(route('comunicaciones.channels.update'), [
        'channel' => 'email',
        'from_name' => 'Intento',
        'reply_to' => 'otro@gmail.com',
        'eligibility' => 'testing',
    ])->assertForbidden();
});
