<?php

namespace SextaNet\LaravelOneclick;

use Illuminate\Database\Eloquent\Model;
use Illuminate\View\View;
use SextaNet\LaravelOneclick\Exceptions\MissingKeysInProduction;
use SextaNet\LaravelOneclick\Exceptions\SandboxNotInstalled;
use SextaNet\LaravelOneclick\Exceptions\UnhandledAPIResponse;
use SextaNet\LaravelOneclick\Models\OneclickCard;
use SextaNet\LaravelOneclick\Models\OneclickTransaction;
use SextaNet\LaravelOneclick\Testing\FakeRequestService;
use SextaNet\LaravelOneclick\Testing\LaravelOneclickFake;
use SextaNet\LaravelOneclick\Testing\OneclickSandbox;
use SextaNet\TransbankSandbox\TransbankSandbox;
use Transbank\Contracts\RequestService;
use Transbank\Webpay\Oneclick;
use Transbank\Webpay\Oneclick\MallInscription;
use Transbank\Webpay\Oneclick\MallTransaction;
use Transbank\Webpay\Oneclick\Responses\InscriptionFinishResponse;
use Transbank\Webpay\Oneclick\Responses\MallTransactionAuthorizeResponse;
use Transbank\Webpay\Options;

class LaravelOneclick
{
    protected const REQUEST_SERVICE = 'laravel-oneclick.request-service';

    protected static bool $testingEnabled = false;

    protected static ?FakeRequestService $fakeInscriptionService = null;

    protected static ?FakeRequestService $fakeTransactionService = null;

    public static function enableTests(): LaravelOneclickFake
    {
        static::$testingEnabled = true;
        static::$fakeInscriptionService = new FakeRequestService;
        static::$fakeTransactionService = new FakeRequestService;

        return new LaravelOneclickFake(
            static::$fakeInscriptionService,
            static::$fakeTransactionService,
        );
    }

    public static function disableTests(): void
    {
        static::$testingEnabled = false;
        static::$fakeInscriptionService = null;
        static::$fakeTransactionService = null;
    }

    public static function useRequestService(?RequestService $service): void
    {
        $service
            ? app()->instance(static::REQUEST_SERVICE, $service)
            : app()->forgetInstance(static::REQUEST_SERVICE);
    }

    public static function fakeSandbox(): OneclickSandbox
    {
        if (! class_exists(TransbankSandbox::class)) {
            throw new SandboxNotInstalled;
        }

        $sandbox = TransbankSandbox::enable();

        if (! app()->bound(static::REQUEST_SERVICE)) {
            static::useRequestService($sandbox->requestService());

            $sandbox->whenDisabled(fn () => static::useRequestService(null));
        }

        return new OneclickSandbox($sandbox);
    }

    protected static function sandboxOptions(): Options
    {
        return new Options(Oneclick::INTEGRATION_API_KEY, Oneclick::INTEGRATION_COMMERCE_CODE, Options::ENVIRONMENT_INTEGRATION);
    }

    public static function instance(): MallInscription
    {
        if (app()->bound(static::REQUEST_SERVICE)) {
            return new MallInscription(static::sandboxOptions(), app(static::REQUEST_SERVICE));
        }

        if (static::$testingEnabled && static::$fakeInscriptionService) {
            $options = new Options(
                Oneclick::INTEGRATION_API_KEY,
                Oneclick::INTEGRATION_COMMERCE_CODE,
                Options::ENVIRONMENT_INTEGRATION
            );

            return new MallInscription($options, static::$fakeInscriptionService);
        }

        return config('oneclick.in_production')
            ? static::createInscriptionForProduction()
            : static::createInscriptionForIntegration();
    }

    protected static function createInscriptionForIntegration(): MallInscription
    {
        return MallInscription::buildForIntegration(
            Oneclick::INTEGRATION_API_KEY,
            Oneclick::INTEGRATION_COMMERCE_CODE
        );
    }

    protected static function createInscriptionForProduction(): MallInscription
    {
        self::checkProductionKeys();

        return MallInscription::buildForProduction(
            config('oneclick.api_key'),
            config('oneclick.commerce_code')
        );
    }

    protected static function checkProductionKeys(): void
    {
        if (! config('oneclick.api_key') || ! config('oneclick.commerce_code') || ! config('oneclick.mall_code')) {
            throw new MissingKeysInProduction;
        }
    }

    protected static function getResponseUrl(): string
    {
        return route('oneclick.response_url');
    }

    protected function getApprovedUrl(): string
    {
        return session()->get('response_url') ?? route('oneclick.approved');
    }

    public static function setApprovedUrl(string $approved_url): void
    {
        session()->put('approved_url', $approved_url);
    }

    public static function setRejectedUrl(string $rejected_url): void
    {
        session()->put('rejected_url', $rejected_url);
    }

    public static function setCancelledUrl(string $cancelled_url): void
    {
        session()->put('cancelled_url', $cancelled_url);
    }

    protected static function pullReturnUrl(string $key): ?string
    {
        $url = session()->pull($key);

        session()->forget(['approved_url', 'rejected_url', 'cancelled_url']);

        return $url;
    }

    public static function registerCard(string $username, string $email): View
    {
        put_oneclick_user_session($username);

        $response = self::instance()
            ->start($username, $email, self::getResponseUrl());

        return view('oneclick::helpers.redirect', [
            'token' => $response->getToken(),
            'url' => $response->getUrlWebpay(),
        ]);
    }

    public static function getResultRegisterCard()
    {
        $response = self::instance()
            ->finish(request('TBK_TOKEN'));

        if (self::inscriptionIsApproved($response)) {
            $model = get_oneclickable_session();

            $model->storeCardOneclick(
                get_oneclick_user_session(),
                $response->getTbkUser(),
                $response->getAuthorizationCode(),
                $response->getCardType(),
                $response->getCardNumber()
            );

            // return dd('approved', $response->getTbkUser());

            $url = static::pullReturnUrl('approved_url');

            return $url ? redirect($url) : view('oneclick::responses.approved');
        }

        if (self::inscriptionIsRejected($response)) {
            $url = static::pullReturnUrl('rejected_url');

            return $url ? redirect($url) : view('oneclick::responses.rejected', compact('response'));
        }

        if (self::inscriptionIsCancelled($response)) {
            $url = static::pullReturnUrl('cancelled_url');

            return $url ? redirect($url) : view('oneclick::responses.cancelled', compact('response'));
        }
    }

    protected static function inscriptionIsApproved(InscriptionFinishResponse $response): bool
    {
        return $response->getResponseCode() === 0;
    }

    protected static function inscriptionIsRejected(InscriptionFinishResponse $response): bool
    {
        return $response->getResponseCode() === -1;
    }

    protected static function inscriptionIsCancelled(InscriptionFinishResponse $response): bool
    {
        return $response->getResponseCode() === -96;
    }

    public static function transactionInstance(): MallTransaction
    {
        if (app()->bound(static::REQUEST_SERVICE)) {
            return new MallTransaction(static::sandboxOptions(), app(static::REQUEST_SERVICE));
        }

        if (static::$testingEnabled && static::$fakeTransactionService) {
            $options = new Options(
                Oneclick::INTEGRATION_API_KEY,
                Oneclick::INTEGRATION_COMMERCE_CODE,
                Options::ENVIRONMENT_INTEGRATION
            );

            return new MallTransaction($options, static::$fakeTransactionService);
        }

        return config('oneclick.in_production')
            ? static::createTransactionForProduction()
            : static::createTransactionForIntegration();
    }

    public static function createTransactionForIntegration(): MallTransaction
    {
        return MallTransaction::buildForIntegration(
            Oneclick::INTEGRATION_API_KEY,
            Oneclick::INTEGRATION_COMMERCE_CODE
        );
    }

    public static function createTransactionForProduction(): MallTransaction
    {
        self::checkProductionKeys();

        return MallTransaction::buildForProduction(
            config('oneclick.api_key'),
            config('oneclick.commerce_code')
        );
    }

    public static function pay(string $username, string $tbk_user, string $parent_buy_order, array $details): MallTransactionAuthorizeResponse
    {
        // dd($parent_buy_order);
        try {
            $response = self::transactionInstance()
                ->authorize(
                    $username,
                    $tbk_user,
                    $parent_buy_order,
                    $details
                );

            return $response;
        } catch (\Exception $e) {
            throw new UnhandledAPIResponse($e->getMessage());
        }
    }

    public static function payAndStore(Model $model, OneclickCard $oneclick_card, array $details): OneclickTransaction
    {
        $parent_order = generate_oneclick_parent_id($model->getOneclickParentId());

        $result = $oneclick_card->pay($parent_order, $details);

        $converted = array_merge(
            format_transaction_response($result),
            get_transactable_fields($model)
        );

        return $oneclick_card->transactions()->create($converted);
    }
}
