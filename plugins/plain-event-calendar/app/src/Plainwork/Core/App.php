<?php declare(strict_types=1);

namespace Plainwork\Core;

include_once __DIR__ . '/Func.php';

/*
injects dependencies into public properties without type hints that equal to the class name
class One
{
    public $two = Two::class;
    public $thee = Three::class;
}
*/
class App
{
    private string $mainFile;
    private array $env = [];

    private $version;
    private $name;
    private $startTime;

    private array $onConstruct = [];
    private array $implementors = [];
// already constructed objects
    private array $constructed = [];

// funcs to run on end of request
    private array $end = [];

    public function __construct(string $mainFile, array $env = [])
    {
        $this->startTime = microtime(true);

        $this->env = $env;

        $this->mainFile = $mainFile;
        $this->version = File::versionStringFromFile($this->mainFile);
        $this->name = File::appNameFromFile($this->mainFile);

        $this->bind(__CLASS__, $this);

        if ('cli' === php_sapi_name()) {
            // register_shutdown_function([$this, 'shutdown']);
        }
    }

    public function shutdown()
    {}

    public function getStartTime()
    {
        return $this->startTime;
    }

    public function end()
    {
        foreach ($this->end as $func) {
            $this->call($func);
        }
    }

    public function onEnd($func): self
    {
        $this->end[] = $func;

        return $this;
    }

    public function env($k)
    {
        return $this->env[$k] ?? null;
    }

    public function getVersion()
    {
        return $this->version;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $v): self
    {
        $this->name = $v;

        return $this;
    }

    public function make(string $class)
    {
        return $this->construct($class);
    }

    public function call($func, ...$args)
    {
        return $this->makeFunc($func)(...$args);
    }

    public function callArray($func, array $args = [])
    {
        return $this->call($func, ...$args);
    }

    public function makeFunc($func)
    {
        if ($func instanceof \Closure) {
            return $func;
        }

    // construct if needed
        if (is_array($func)) {
            if (!is_object($func[0])) {
                $func[0] = $this->construct($func[0]);
            }
            $className = get_class($func[0]);
            $methodName = $func[1];
        } else {
            if (!is_object($func)) {
                $func = $this->construct($func);
            }
            $className = get_class($func);
            $methodName = '__invoke';
        }

        return $func;
    }

// binds an already instantiated object
    public function bind(string $class, object $instance)
    {
        if (!($instance instanceof $class)) {
            throw new \InvalidArgumentException(get_class($instance) . ' should be ' . $class);
        }
        $this->constructed[$class] = $instance;

        return $this;
    }

// builds a middleware queue of functions each calling next
    public function buildPipeline(array $funcs): callable
    {
        $func = array_shift($funcs);
        $func = $this->makeFunc($func);

        foreach ($funcs as $decorator) {
            $func = function (...$args) use ($decorator, $func) {
                $args[] = $func;
                $decorator = $this->makeFunc($decorator);

                return $decorator(...$args);
            };
        }

        return $func;
    }

// implements an interface
    public function implement(string $interfaceName, string $className): self
    {
        $this->implementors[$interfaceName] = $className;

        return $this;
    }

    private function construct(string $class): object
    {
    // already constructed?
        if (isset($this->constructed[$class])) {
            return $this->constructed[$class];
        }

    // interface?
        $concreteClass = $this->implementors[$class] ?? $class;

        $ret = $this->constructorInjector($concreteClass);
        $this->constructed[$class] = $ret;

    // any on construct decorators?
        $constructDecorators = $this->onConstruct[$class] ?? [];
        foreach ($constructDecorators as $func) {
            $this->call($func, $ret);
        }

        return $ret;
    }

    private function constructorInjector(string $class)
    {
        $publicArgs = get_class_vars($class);
        if (false === $publicArgs) {
            throw new \Exception($class . ' class does not exist');
        }
        // var_dump($publicArgs);

        // $publicArgs = array_filter($publicArgs, 'is_string');
    // temp hack - assume it's a namespaced class name otherwise skip
        $publicArgs = array_filter($publicArgs, fn($e) => is_string($e) && false !== strpos($e, '\\'));

        if ($publicArgs) {
            return $this->constructPublicStringPropInjector($publicArgs, $class);
        }

        return $this->constructConstructorArgInjector($class);
    }

/**
 * constuct strategy:
 * inject through class public string properties assuming they contain the required class names
 * assume the class constructor has no params
 */
    private function constructPublicStringPropInjector(array $args, string $class)
    {
        $ret = new $class();
        foreach ($args as $propName => $propClass) {
            if (!(class_exists($propClass) or interface_exists($propClass))) {
                echo 'CLASS ' . $propClass . ' NOT FOUND AT ' . $class;
            }
            $ret->{$propName} = $this->make($propClass);
        }

        return $ret;
    }

/**
 * constuct strategy: inject through constructor arguments, requires reflection
 */
    private function constructConstructorArgInjector(string $class)
    {
        $args = [];

        $classReflection = new \ReflectionClass($class);
        $methodName = '__construct';
        if ($classReflection->hasMethod($methodName)) {
            $methodReflection = $classReflection->getMethod('__construct');
            $constructorParams = $methodReflection->getParameters();
            foreach ($constructorParams as $param) {
                $argName = $param->getName();
                $argType = $param->getType();
                if (!method_exists($argType, 'getName')) {
                    continue;
                }
                $argClass = $argType->getName();
                $args[$argName] = $this->make($argClass);
            }
        }

        $ret = new $class(...$args);

        return $ret;
    }

// registers a decorator function that will be called on object construction
    public function onConstruct(string $class, $func): self
    {
        $this->onConstruct[$class] ??= [];
        $this->onConstruct[$class][] = $func;

        return $this;
    }

    public function getMainFile(): string
    {
        return $this->mainFile;
    }
}
