<?php

/*
 * This file is part of PhpSpecMigrate, a tool to assist on the migration
 * from phpspec <=8.* to phpspec 9.*
 *
 * (c) Marcello Duarte <marcello.duarte@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PhpSpec\Migrate\Naming;

/**
 * Value object describing the class a legacy spec specifies.
 *
 * Given a legacy spec's namespace and class name, it resolves:
 *  - the fully-qualified class-under-test (dropping the leading `spec\` namespace
 *    segment and the trailing `Spec` class suffix);
 *  - the short class name used to reference it in the generated file;
 *  - the property name under which the subject is stored in the new DSL.
 *
 * For example the spec `spec\App\Service\OrderProcessorSpec` targets the class
 * `App\Service\OrderProcessor`, referenced as `OrderProcessor`, held in
 * `$this->orderProcessor`.
 */
final class SpecTarget
{
    /**
     * @param string $classFqcn the fully-qualified name of the class-under-test
     * @param string $shortName the unqualified name of the class-under-test
     */
    private function __construct(
        private readonly string $classFqcn,
        private readonly string $shortName,
    ) {
    }

    /**
     * Builds a target from the legacy spec's namespace and class name.
     *
     * @param string $namespace the spec's namespace (e.g. `spec\App\Service`)
     * @param string $className the spec's class name (e.g. `OrderProcessorSpec`)
     *
     * @return self the resolved class-under-test descriptor
     */
    public static function fromSpec(string $namespace, string $className): self
    {
        $targetNamespace = self::stripSpecPrefix($namespace);
        $shortName = preg_replace('/Spec$/', '', $className) ?? $className;

        $fqcn = $targetNamespace === ''
            ? $shortName
            : $targetNamespace . '\\' . $shortName;

        return new self($fqcn, $shortName);
    }

    /**
     * Returns the fully-qualified name of the class-under-test.
     *
     * @return string the FQCN, e.g. `App\Service\OrderProcessor`
     */
    public function classFqcn(): string
    {
        return $this->classFqcn;
    }

    /**
     * Returns the unqualified name of the class-under-test.
     *
     * @return string the short name, e.g. `OrderProcessor`
     */
    public function shortName(): string
    {
        return $this->shortName;
    }

    /**
     * Returns the property name used to store the subject in the new DSL.
     *
     * This is the short class name with a lower-cased first letter, e.g.
     * `OrderProcessor` becomes `orderProcessor` (accessed as `$this->orderProcessor`).
     *
     * @return string the subject property name
     */
    public function subjectProperty(): string
    {
        return lcfirst($this->shortName);
    }

    /**
     * Removes the conventional leading `spec` namespace segment, if present.
     *
     * @param string $namespace the spec's namespace
     *
     * @return string the namespace of the class-under-test (empty for a root-level spec)
     */
    private static function stripSpecPrefix(string $namespace): string
    {
        if ($namespace === 'spec') {
            return '';
        }

        if (str_starts_with($namespace, 'spec\\')) {
            return substr($namespace, strlen('spec\\'));
        }

        return $namespace;
    }
}
