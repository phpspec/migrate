<?php

namespace spec\App\Service;

use App\Service\UserService;
use App\Repository\UserRepository;
use App\Mailer;
use PhpSpec\ObjectBehavior;
use Prophecy\Argument;

class UserServiceSpec extends ObjectBehavior
{
    function let(UserRepository $repository, Mailer $mailer)
    {
        $this->beConstructedWith($repository, $mailer);
    }

    function it_is_initializable()
    {
        $this->shouldHaveType(UserService::class);
    }

    function it_returns_the_display_name(UserRepository $repository)
    {
        $repository->find(1)->willReturn('Alice');

        $this->displayName(1)->shouldReturn('Alice');
    }

    function it_sends_a_welcome_email(UserRepository $repository, Mailer $mailer)
    {
        $repository->find(Argument::any())->willReturn('Bob');

        $this->welcome(2);

        $mailer->send('Bob')->shouldHaveBeenCalled();
    }

    function it_throws_when_the_user_is_missing(UserRepository $repository)
    {
        $repository->find(99)->willReturn(null);

        $this->shouldThrow(\RuntimeException::class)->during('displayName', [99]);
    }
}
