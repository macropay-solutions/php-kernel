<?php

namespace MacropaySolutions\Kernel\View;

use MacropaySolutions\Kernel\Container\Container;
use MacropaySolutions\Kernel\Support\Str;
use MacropaySolutions\Kernel\View\Compilers\ComponentTagCompiler;
use MacropaySolutions\Kernel\View\Compilers\TemplateCompiler;
use InvalidArgumentException;

class DynamicComponent extends Component
{
    /**
     * The name of the component.
     *
     * @var string
     */
    public $component;

    /**
     * The component tag compiler instance.
     *
     * @var \MacropaySolutions\Kernel\View\Compilers\ComponentTagCompiler
     */
    protected static $compiler;

    /**
     * The cached component classes.
     *
     * @var array
     */
    protected static $componentClasses = [];

    /**
     * The names of the attributes that were bound on the component tag.
     */
    protected array $boundAttributes = [];

    /**
     * The methods that should be ignored.
     *
     * @var array
     */
    protected $except = ['withBoundAttributes'];

    /**
     * Create a new component instance.
     *
     * @param string $component
     * @return void
     */
    public function __construct(string $component)
    {
        if (1 !== \preg_match('/^[\w\-:.]+$/D', $component)) {
            throw new InvalidArgumentException('Invalid component name [' . $component . '].');
        }

        $this->component = $component;
    }

    /**
     * Get the view / contents that represent the component.
     *
     * @return \MacropaySolutions\Kernel\Contracts\View\View|string
     */
    public function render()
    {
        $template = <<<'EOF'
<?php extract(
    collect(
        $attributes->getAttributes()
    )->mapWithKeys(
        fn($value, $key) => [MacropaySolutions\Kernel\Support\Str::camel(str_replace([':', '.'], ' ', $key)) => $value]
    )->all(),
    EXTR_SKIP
); ?>
{{ props }}
<x-{{ component }} {{ bindings }} {{ attributes }}>
{{ slots }}
{{ defaultSlot }}
</x-{{ component }}>
EOF;

        return function ($data) use ($template) {
            $bindings = $this->bindings($class = $this->classForComponent());

            foreach ($bindings as $key) {
                if (!\is_string($key) || 1 !== \preg_match('/^[a-zA-Z_][\w\-:.]*$/D', $key)) {
                    throw new InvalidArgumentException(
                        'Invalid attribute name [' . $key . '] for component [' . $this->component . '].'
                    );
                }
            }

            return str_replace(
                [
                    '{{ component }}',
                    '{{ props }}',
                    '{{ bindings }}',
                    '{{ attributes }}',
                    '{{ slots }}',
                    '{{ defaultSlot }}',
                ],
                [
                    $this->component,
                    $this->compileProps($bindings),
                    $this->compileBindings($bindings),
                    class_exists($class) ? '{{ $attributes }}' : '',
                    $this->compileSlots($data['__framework_slots']),
                    '{{ $slot ?? "" }}',
                ],
                $template
            );
        };
    }

    /**
     * Set the names of the attributes that were bound on the component tag.
     */
    public function withBoundAttributes(array $attributes): static
    {
        $this->boundAttributes = $attributes;

        return $this;
    }

    /**
     * Set the extra attributes that the component should make available.
     *
     * @param array $attributes
     * @return $this
     */
    public function withAttributes(array $attributes)
    {
        // a class target outputs the bound attributes it does not take as data, so they are escaped like on its own tag
        if ([] !== $this->boundAttributes && \class_exists($class = $this->classForComponent())) {
            [$data] = $this->compiler()->partitionDataAndAttributes($class, $attributes);

            foreach ($this->boundAttributes as $key) {
                if (\array_key_exists($key, $attributes) && !$data->has($key)) {
                    $attributes[$key] = TemplateCompiler::sanitizeComponentAttribute($attributes[$key]);
                }
            }
        }

        return parent::withAttributes($attributes);
    }

    /**
     * Compile the @props directive for the component.
     *
     * @param array $bindings
     * @return string
     */
    protected function compileProps(array $bindings)
    {
        if ([] === $bindings) {
            return '';
        }

        return '@props(' . '[\'' . implode(
            '\',\'',
            collect($bindings)->map(function ($dataKey) {
                return Str::camel($dataKey);
            })->all()
        ) . '\']' . ')';
    }

    /**
     * Compile the bindings for the component.
     *
     * @param array $bindings
     * @return string
     */
    protected function compileBindings(array $bindings)
    {
        return collect($bindings)->map(function ($key) {
            return ':' . $key . '="$' . Str::camel(str_replace([':', '.'], ' ', $key)) . '"';
        })->implode(' ');
    }

    /**
     * Compile the slots for the component.
     *
     * @param array $slots
     * @return string
     */
    protected function compileSlots(array $slots)
    {
        return collect($slots)->map(function ($slot, $name) {
            if (1 !== \preg_match('/^[a-zA-Z_]\w*$/D', (string)$name)) {
                throw new InvalidArgumentException(
                    'Invalid slot name [' . $name . '] for component [' . $this->component . '].'
                );
            }

            return $name === '__default' ? null : '<x-slot name="' . $name . '" :attributes="$' . $name .
                '->attributes">{{ $' . $name . ' }}</x-slot>';
        })->filter()->implode(PHP_EOL);
    }

    /**
     * Get the class for the current component.
     *
     * @return string
     */
    protected function classForComponent()
    {
        if (isset(static::$componentClasses[$this->component])) {
            return static::$componentClasses[$this->component];
        }

        return static::$componentClasses[$this->component] =
            $this->compiler()->componentClass($this->component);
    }

    /**
     * Get the names of the variables that should be bound to the component.
     *
     * @param string $class
     * @return array
     */
    protected function bindings(string $class)
    {
        [$data, $attributes] = $this->compiler()->partitionDataAndAttributes(
            $class,
            $this->attributes->getAttributes()
        );

        return array_keys($data->all());
    }

    /**
     * Get an instance of the Template tag compiler.
     *
     * @return \MacropaySolutions\Kernel\View\Compilers\ComponentTagCompiler
     */
    protected function compiler()
    {
        if (!static::$compiler) {
            static::$compiler = new ComponentTagCompiler(
                Container::getInstance()->make('template.compiler')->getClassComponentAliases(),
                Container::getInstance()->make('template.compiler')->getClassComponentNamespaces(),
                Container::getInstance()->make('template.compiler')
            );
        }

        return static::$compiler;
    }
}
