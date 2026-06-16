<?php

use App\Service\UserService;
use App\Repository\UserRepository;
use App\Mailer;

describe(UserService::class, function () {
    let('userService', fn(UserRepository $repository, Mailer $mailer) => new UserService($repository, $mailer));
    it("is initializable", function () {
        expect($this->userService)->toBeAnInstanceOf(UserService::class);
    });
    it("returns the display name", function (UserRepository $repository) {
        allow($repository->find(1))->toReturn('Alice');
        expect($this->userService->displayName(1))->toBe('Alice');
    });
    it("sends a welcome email", function (UserRepository $repository, Mailer $mailer) {
        allow($repository->find(any()))->toReturn('Bob');
        $this->userService->welcome(2);
        expect($mailer->send('Bob'))->toHaveBeenCalled();
    });
    it("throws when the user is missing", function (UserRepository $repository) {
        allow($repository->find(99))->toReturn(null);
        expect(fn() => $this->userService->displayName(99))->toThrow(\RuntimeException::class);
    });
});
