<?php

namespace App\Console\Commands;

use App\Services\Mail\SystemMailCatalog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

class PreviewAccountMail extends Command
{
    protected $signature = 'mail:preview';

    protected $description = 'Genera vistas previas ficticias de correos de acceso, sin enviar mensajes (solo local/testing)';

    public function handle(SystemMailCatalog $catalog): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('Las vistas previas solo se pueden generar en local o testing.');

            return self::FAILURE;
        }

        if (config('filesystems.disks.local.driver') !== 'local') {
            $this->error('Las vistas previas requieren que el disco local use almacenamiento local.');

            return self::FAILURE;
        }

        $disk = Storage::disk('local');
        foreach ($catalog->samplesForCli() as $name => $sample) {
            $email = (new Email)
                ->from(new Address(config('mail.from.address'), config('mail.from.name')))
                ->to(SystemMailCatalog::SAMPLE_EMAIL)
                ->subject($sample['subject'])
                ->html($sample['html'])
                ->text($sample['text']);

            foreach (['html' => $sample['html'], 'txt' => $sample['text'], 'eml' => $email->toString()] as $extension => $contents) {
                $path = "mail-previews/{$name}.{$extension}";
                if (! $disk->put($path, $contents)) {
                    $this->error("No se pudo escribir la vista previa: {$path}");

                    return self::FAILURE;
                }
            }
        }

        $this->info('Vistas previas HTML, TXT y EML: '.$disk->path('mail-previews'));
        $this->comment('Datos ficticios y enlaces no utilizables. No se enviaron correos ni se modificaron usuarios.');

        return self::SUCCESS;
    }
}
