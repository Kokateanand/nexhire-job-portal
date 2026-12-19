<?php
/**
 * NexHire - Service Container
 * Lightweight dependency injection and service locator container.
 */
if (!class_exists('Container', false)) {
class Container {
    private static ?Container $instance = null;
    private array $bindings = [];
    private array $instances = [];

    public static function getInstance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
            self::$instance->autoBootstrap();
        }
        return self::$instance;
    }

    /**
     * Static shortcut: resolve a service from the container
     */
    public static function make(string $abstract): mixed {
        return self::getInstance()->get($abstract);
    }

    /**
     * Static shortcut: register a binding
     */
    public static function bindService(string $abstract, callable|string $concrete): void {
        self::getInstance()->bind($abstract, $concrete);
    }

    /**
     * Static shortcut: register a singleton
     */
    public static function singletonService(string $abstract, callable|string|object $concrete): void {
        self::getInstance()->singleton($abstract, $concrete);
    }

    /**
     * Reset the container state
     */
    public static function reset(): void {
        if (self::$instance !== null) {
            self::$instance->bindings = [];
            self::$instance->instances = [];
        }
        self::$instance = null;
    }

    /**
     * Automatically bootstrap container adapters based on environment
     */
    public function autoBootstrap(): void {
        $env = (function_exists('env') ? env('APP_ENV') : getenv('APP_ENV')) ?: (defined('APP_ENV') ? APP_ENV : 'production');
        $isTesting = ($env === 'testing') || defined('NEXHIRE_TEST_MODE');

        if ($isTesting) {
            self::bootstrapTesting();
        } else {
            self::bootstrapProduction();
        }
    }

    /**
     * Bootstrap Mock Adapters for isolated test runs
     */
    public static function bootstrapTesting(): void {
        $c = self::getInstance();
        $c->singleton(\App\Contracts\MailerInterface::class, function() {
            return new \App\Services\Adapters\ArrayMailer();
        });

        $c->singleton(\App\Contracts\PaymentGatewayInterface::class, function() {
            return new \App\Services\Adapters\MockPaymentGateway();
        });

        $c->singleton(\App\Contracts\AIServiceInterface::class, function() {
            return new \App\Services\Adapters\MockAIService();
        });
    }

    /**
     * Resolve active production PaymentGatewayInterface from Admin Settings or .env
     */
    public static function resolvePaymentGatewayAdapter(?string $gatewayOverride = null): \App\Contracts\PaymentGatewayInterface {
        $gw = strtolower(trim((string)($gatewayOverride ?? '')));
        if ($gw === '') {
            if (function_exists('getSetting')) {
                $gw = strtolower(trim((string)getSetting('payment_gateway', '')));
            }
            if ($gw === '' || $gw === 'simulated') {
                $envGw = function_exists('env') ? (string)env('PAYMENT_GATEWAY', '') : '';
                if ($envGw !== '') {
                    $gw = strtolower(trim($envGw));
                }
            }
        }

        return match ($gw) {
            'stripe'  => new \App\Services\Adapters\StripeGatewayAdapter(),
            'phonepe' => new \App\Services\Adapters\PhonePeGatewayAdapter(),
            default   => new \App\Services\Adapters\RazorpayGatewayAdapter(),
        };
    }

    /**
     * Bootstrap Production Adapters
     */
    public static function bootstrapProduction(): void {
        $c = self::getInstance();
        $c->singleton(\App\Contracts\MailerInterface::class, function() {
            return new \App\Services\Adapters\PhpMailerAdapter();
        });

        $c->bind(\App\Contracts\PaymentGatewayInterface::class, function() {
            return self::resolvePaymentGatewayAdapter();
        });

        $c->singleton(\App\Contracts\AIServiceInterface::class, function() {
            return new \App\Services\Adapters\GeminiAIService();
        });
    }

    /**
     * Bind a resolver to an identifier
     */
    public function bind(string $abstract, callable|string $concrete): void {
        $this->bindings[$abstract] = $concrete;
    }

    /**
     * Bind a singleton instance
     */
    public function singleton(string $abstract, callable|string|object $concrete): void {
        if (is_object($concrete) && !is_callable($concrete)) {
            $this->instances[$abstract] = $concrete;
            return;
        }

        $this->bindings[$abstract] = function(Container $c) use ($concrete, $abstract) {
            if (!isset($c->instances[$abstract])) {
                $c->instances[$abstract] = is_callable($concrete) ? $concrete($c) : $c->resolve($concrete);
            }
            return $c->instances[$abstract];
        };
    }

    /**
     * Resolve a service or class
     */
    public function get(string $abstract): mixed {
        if (isset($this->instances[$abstract])) {
            return $this->instances[$abstract];
        }

        if (isset($this->bindings[$abstract])) {
            $resolver = $this->bindings[$abstract];
            return is_callable($resolver) ? $resolver($this) : $this->resolve($resolver);
        }

        return $this->resolve($abstract);
    }

    /**
     * Check if a binding exists
     */
    public function has(string $abstract): bool {
        return isset($this->bindings[$abstract]) || isset($this->instances[$abstract]) || class_exists($abstract);
    }

    /**
     * Resolve class instance using reflection
     */
    private function resolve(string $className): object {
        if (!class_exists($className)) {
            throw new InvalidArgumentException("Container: Target class [{$className}] does not exist.");
        }

        $ref = new ReflectionClass($className);
        if (!$ref->isInstantiable()) {
            throw new RuntimeException("Container: Class [{$className}] is not instantiable.");
        }

        $constructor = $ref->getConstructor();
        if ($constructor === null || $constructor->getNumberOfParameters() === 0) {
            return new $className();
        }

        $params = $constructor->getParameters();
        $dependencies = [];
        foreach ($params as $param) {
            $type = $param->getType();
            if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
                $dependencies[] = $this->get($type->getName());
            } elseif ($param->isDefaultValueAvailable()) {
                $dependencies[] = $param->getDefaultValue();
            } else {
                throw new RuntimeException("Container: Cannot resolve parameter [{$param->getName()}] for class [{$className}].");
            }
        }

        return $ref->newInstanceArgs($dependencies);
    }
}
}

if (!class_exists('App\\Core\\Container')) {
    class_alias('Container', 'App\\Core\\Container');
}
