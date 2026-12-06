<?php

declare(strict_types=1);

namespace Tests\Api\Ui\Controller;

use App\Domain\Model\User\User;
use App\Infrastructure\Security\User\SfUserAdministrator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Routing\RouterInterface;

use function sprintf;

abstract class ControllerTest extends WebTestCase
{
    protected KernelBrowser $client;
    protected RouterInterface $router;
    protected EntityManagerInterface $entityManager;

    protected function initClient(): void
    {
        $this->client        = static::createClient();
        $this->router        = static::getContainer()->get(RouterInterface::class);
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);

        // The login throttling counts failed logins in this cache pool, which
        // lives on disk and outlives the test and the run: without clearing
        // it, running the suite a few times within a minute used up the
        // per-address allowance and every later login answered "Too many
        // failed login attempts". Each test starts with no attempts counted.
        static::getContainer()->get('cache.rate_limiter')->clear();
    }
}
