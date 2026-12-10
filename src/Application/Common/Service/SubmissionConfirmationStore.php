<?php

declare(strict_types=1);

namespace App\Application\Common\Service;

use Symfony\Component\HttpFoundation\Request;

final class SubmissionConfirmationStore
{
    /** @param array<string, string|null> $confirmation */
    public function put(Request $request, string $scope, array $confirmation): void
    {
        $request->getSession()->set($this->key($scope), $confirmation);
    }

    /** @return array<string, string|null>|null */
    public function get(Request $request, string $scope): ?array
    {
        if ($request->query->getBoolean('new')) {
            $request->getSession()->remove($this->key($scope));

            return null;
        }

        $value = $request->getSession()->get($this->key($scope));

        return \is_array($value) ? $value : null;
    }

    private function key(string $scope): string
    {
        return sprintf('_submission_confirmation.%s', $scope);
    }
}
