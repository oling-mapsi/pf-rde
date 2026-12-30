<?php

declare(strict_types=1);

namespace App\Application\Request\Service;

use Symfony\Component\Validator\Constraints as Assert;

final class RequestResponseFilePolicy
{
    public const MAX_FILE_BYTES = 20 * 1024 * 1024;
    public const EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'csv', 'xlsx', 'geojson', 'zip'];

    public static function constraint(): Assert\File
    {
        return new Assert\File(
            maxSize: self::MAX_FILE_BYTES,
            extensions: [
                'pdf' => ['application/pdf'],
                'jpg' => ['image/jpeg'],
                'jpeg' => ['image/jpeg'],
                'png' => ['image/png'],
                'csv' => ['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'],
                'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
                'geojson' => ['application/geo+json', 'application/json', 'text/plain'],
                'zip' => ['application/zip', 'application/x-zip-compressed'],
            ],
            maxSizeMessage: 'Le fichier de restitution ne doit pas dépasser 20 Mo.',
            mimeTypesMessage: 'Le contenu du fichier ne correspond pas à un format autorisé.',
            extensionsMessage: 'Format non autorisé. Utilisez PDF, JPEG, PNG, CSV, XLSX, GeoJSON ou ZIP.',
        );
    }
}
