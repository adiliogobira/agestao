<?php
namespace App\Module\Fiscal\Service;

use Symfony\Component\HttpFoundation\File\UploadedFile;

final class PrivateFileStorage
{
    public function __construct(private readonly string $privateDir) {}

    public function storeCertificate(UploadedFile $file, int $tenantId): string
    {
        if (!in_array(strtolower($file->getClientOriginalExtension()), ['p12', 'pfx'], true)) {
            throw new \InvalidArgumentException('Envie um certificado A1 .p12 ou .pfx.');
        }
        $dir = rtrim($this->privateDir, '/').'/certificates/'.$tenantId;
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new \RuntimeException('Não foi possível criar o diretório privado.');
        }
        $name = bin2hex(random_bytes(20)).'.'.$file->guessExtension();
        $file->move($dir, $name);
        chmod($dir.'/'.$name, 0600);
        return 'certificates/'.$tenantId.'/'.$name;
    }
}
