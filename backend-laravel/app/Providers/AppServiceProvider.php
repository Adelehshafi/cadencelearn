<?php

namespace App\Providers;

use App\Contracts\LanguageModel;
use App\Contracts\PaymentGateway;
use App\Contracts\SmsGateway;
use App\Services\AiTeachingAssistantService;
use App\Services\ChatCompletionsModel;
use App\Services\Sms\KavenegarGateway;
use App\Services\Sms\LogSmsGateway;
use App\Services\ZarinpalGateway;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PaymentGateway::class, ZarinpalGateway::class);
        $this->app->bind(LanguageModel::class, ChatCompletionsModel::class);
        $this->app->bind(SmsGateway::class, fn (): SmsGateway => match (config()->string('cadence.sms.driver')) {
            'kavenegar' => new KavenegarGateway(config()->string('cadence.sms.kavenegar_key')),
            default => new LogSmsGateway,
        });
        $this->app->bind(AiTeachingAssistantService::class, fn (Application $app): AiTeachingAssistantService => new AiTeachingAssistantService(
            config()->string('cadence.assistant.endpoint') === '' ? null : $app->make(LanguageModel::class),
        ));
    }

    public function boot(): void
    {
        // Outside production, a forgotten eager load (N+1) is an error and not a slow page.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Named limits, because plain `throttle:5,1` and `throttle:60,1` share one counter per visitor.
        $perMinute = ['read' => 120, 'write' => 30, 'login' => 5, 'webhooks' => 300, 'chunks' => 600];

        foreach ($perMinute as $name => $limit) {
            RateLimiter::for($name, fn (Request $request) => Limit::perMinute($limit)->by($name.'|'.($request->user()->id ?? $request->ip())));
        }
    }
}
