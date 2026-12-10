<?php

declare(strict_types=1);

namespace App\Tests\Application\Request;

use App\Domain\Access\Entity\ExternalResourceRequest;
use App\Domain\Agent\Entity\AgentRequest;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

final class RequestWorkflowValidationTest extends TestCase
{
    public function testAgentResponseIsRequiredOnlyForANewResponseTransition(): void
    {
        $request = (new AgentRequest())->setStatus(AgentRequest::STATUS_PROCESSED);
        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();

        self::assertCount(1, $validator->validate($request));

        $request->rememberPersistedStatus();
        self::assertCount(0, $validator->validate($request));
    }

    public function testExternalResponseIsRequiredOnlyForANewResponseTransition(): void
    {
        $request = (new ExternalResourceRequest())->setStatus(ExternalResourceRequest::STATUS_PROCESSED);
        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();

        self::assertCount(1, $validator->validate($request));

        $request->rememberPersistedStatus();
        self::assertCount(0, $validator->validate($request));
    }
}
