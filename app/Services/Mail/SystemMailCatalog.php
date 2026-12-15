<?php

namespace App\Services\Mail;

use App\Enums\UserStatus;
use App\Models\User;
use App\Services\TemplateHtmlView;
use Illuminate\Notifications\Messages\MailMessage;

/** Read-only catalog and synthetic previews for fixed transactional system emails. */
final class SystemMailCatalog
{
    /** @var array<int, string> */
    public const KEYS = ['invitacion', 'recuperacion', 'verificacion'];

    public const SAMPLE_NAME = 'Andrea Martínez';

    public const SAMPLE_EMAIL = 'andrea@example.test';

    private const RESET_PREVIEW_URL = 'https://preview.example.invalid/reset-password/SOLO-VISTA-PREVIA?email=andrea%40example.test';

    private const VERIFY_PREVIEW_URL = 'https://preview.example.invalid/email/verify/0/SOLO-VISTA-PREVIA';

    public function __construct(
        private AccountMailFactory $factory,
        private TemplateHtmlView $htmlView,
    ) {}

    /**
     * @return array<int, array{key: string, name: string, category: string, trigger: string, description: string, subject: string, note: string}>
     */
    public function catalog(): array
    {
        $appName = (string) config('app.name');

        return [
            [
                'key' => 'invitacion',
                'name' => 'Invitación de cuenta',
                'category' => 'Acceso y seguridad',
                'trigger' => 'Al invitar o reenviar acceso a un usuario nuevo',
                'description' => 'Permite que la persona invitada cree su contraseña inicial y active su cuenta.',
                'subject' => "Te invitaron a {$appName}",
                'note' => 'Correo automático del sistema. No depende de reglas de clientes ni de autorizaciones de comunicación.',
            ],
            [
                'key' => 'recuperacion',
                'name' => 'Recuperación de contraseña',
                'category' => 'Acceso y seguridad',
                'trigger' => 'Al solicitar restablecer contraseña desde el acceso',
                'description' => 'Envía un enlace temporal de un solo uso para definir una contraseña nueva.',
                'subject' => "Restablece tu contraseña en {$appName}",
                'note' => 'Correo automático del sistema. No depende de reglas de clientes ni de autorizaciones de comunicación.',
            ],
            [
                'key' => 'verificacion',
                'name' => 'Verificación de correo',
                'category' => 'Acceso y seguridad',
                'trigger' => 'Al cambiar correo en el perfil o reenviar verificación',
                'description' => 'Confirma que la nueva dirección de correo electrónico pertenece al titular de la cuenta.',
                'subject' => "Confirma tu correo en {$appName}",
                'note' => 'Correo automático del sistema. No depende de reglas de clientes ni de autorizaciones de comunicación.',
            ],
        ];
    }

    /**
     * @return array{key: string, name: string, category: string, trigger: string, description: string, subject: string, html: string, text: string, notice: string}|null
     */
    public function renderForWeb(string $key): ?array
    {
        $sample = $this->buildSample($key);
        if ($sample === null) {
            return null;
        }

        return [
            'key' => $sample['meta']['key'],
            'name' => $sample['meta']['name'],
            'category' => $sample['meta']['category'],
            'trigger' => $sample['meta']['trigger'],
            'description' => $sample['meta']['description'],
            'subject' => $sample['subject'],
            'html' => $this->htmlView->withStrictCsp($sample['html']),
            'text' => $sample['text'],
            'notice' => 'Vista previa con datos ficticios y enlaces no utilizables. Este correo es automático del sistema y no genera envíos ni modifica cuentas.',
        ];
    }

    /**
     * @return array<string, array{subject: string, html: string, text: string}>
     */
    public function samplesForCli(): array
    {
        $samples = [];
        foreach (self::KEYS as $key) {
            $sample = $this->buildSample($key);
            if ($sample !== null) {
                $samples[$key] = [
                    'subject' => $sample['subject'],
                    'html' => $sample['html'],
                    'text' => $sample['text'],
                ];
            }
        }

        return $samples;
    }

    /**
     * @return array{meta: array<string, string>, subject: string, html: string, text: string}|null
     */
    private function buildSample(string $key): ?array
    {
        $meta = collect($this->catalog())->firstWhere('key', $key);
        if (! is_array($meta)) {
            return null;
        }

        $message = $this->buildMessage($key);
        if ($message === null) {
            return null;
        }

        $data = $message->data();

        return [
            'meta' => $meta,
            'subject' => (string) $message->subject,
            'html' => view($message->view['html'], $data)->render(),
            'text' => view($message->view['text'], $data)->render(),
        ];
    }

    private function buildMessage(string $key): ?MailMessage
    {
        // Las muestras nunca consultan usuarios reales ni emiten tokens utilizables.
        $pendingUser = new User([
            'name' => self::SAMPLE_NAME,
            'email' => self::SAMPLE_EMAIL,
            'status' => UserStatus::Pending,
        ]);
        $activeUser = new User([
            'name' => self::SAMPLE_NAME,
            'email' => self::SAMPLE_EMAIL,
            'status' => UserStatus::Active,
        ]);

        if ($key === 'invitacion') {
            $message = $this->factory->invitation($pendingUser, 'SOLO-VISTA-PREVIA');
            $message->viewData['actionUrl'] = self::RESET_PREVIEW_URL;

            return $message;
        }

        if ($key === 'recuperacion') {
            $message = $this->factory->passwordReset($activeUser, 'SOLO-VISTA-PREVIA');
            $message->viewData['actionUrl'] = self::RESET_PREVIEW_URL;

            return $message;
        }

        if ($key === 'verificacion') {
            return $this->factory->verification($activeUser, self::VERIFY_PREVIEW_URL);
        }

        return null;
    }
}
