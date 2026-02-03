<?php
declare(strict_types=1);

namespace App\View;

use RuntimeException;

/**
 * -------------------------------------------------------------------------
 * ViewFactory
 * -------------------------------------------------------------------------
 *
 * Non-programmer explanation:
 * This is the "view engine".
 *
 * Responsibilities:
 * 1) Find view files in resources/views
 * 2) Compile Blade-like directives into PHP
 * 3) Execute the compiled template and capture output
 * 4) Support layouts via @extends and @yield
 * 5) Support sections via @section and @endsection
 * 6) Support includes via @include
 *
 * IMPORTANT rule:
 * - Includes must never break the parent view's section stack.
 *   That is why we use isolated render contexts per make() call.
 */
final class ViewFactory
{
    /**
     * @var string[]
     */
    private array $paths;

    private string $compiledPath;
    private Compiler $compiler;

    /**
     * Context stack for nested renders (include calls view() again).
     * Each make() call gets its own context.
     *
     * @var array<int, array{
     *   sections: array<string,string>,
     *   sectionStack: string[],
     *   extends: ?string,
     *   renderingSection: ?string,
     *   parentSectionContent: string
     * }>
     */
    private array $contextStack = [];

    public function __construct(array $paths, string $compiledPath, Compiler $compiler)
    {
        $this->paths = $paths;
        $this->compiledPath = rtrim($compiledPath, '/');
        $this->compiler = $compiler;
    }

    /**
     * Render a view by name (dot notation maps to folders).
     *
     * Example:
     *   $html = $factory->make('home', ['name' => 'Lawrence']);
     *
     * @param array<string, mixed> $data
     */
    public function make(string $view, array $data = []): string
    {
        // Push a fresh context for this render call.
        $this->pushContext();

        try {
            $compiled = $this->compile($view);

            // Make the factory available to templates
            $__viewFactory = $this;

            // Extract data into local scope for the view
            extract($data, EXTR_SKIP);

            ob_start();
            require $compiled;
            $contents = (string) ob_get_clean();

            // If this view declared @extends, we render the layout and return it.
            $extends = $this->currentExtends();
            if ($extends !== null) {
                $this->setExtends(null);

                $compiledLayout = $this->compile($extends);

                ob_start();
                require $compiledLayout;
                return (string) ob_get_clean();
            }

            // Otherwise it's a normal view (or an include) – return its output.
            return $contents;
        } finally {
            // Always pop context so nested renders never leak state.
            $this->popContext();
        }
    }

    // ---------------------------------------------------------------------
    // Layout support
    // ---------------------------------------------------------------------

    /**
     * Called from compiled templates:
     *   @extends('layouts.app')
     */
    public function extend(string $view): void
    {
        $this->setExtends($view);
    }

    // ---------------------------------------------------------------------
    // Sections support
    // ---------------------------------------------------------------------

    /**
     * Start collecting output for a section.
     *
     * Called from compiled templates:
     *   @section('content')
     */
    public function startSection(string $name): void
    {
        $ctx =& $this->currentContext();

        $ctx['sectionStack'][] = $name;

        // If this section already exists (e.g. child overrides), keep it as "parent"
        // so @parent can reference it.
        $ctx['parentSectionContent'] = $ctx['sections'][$name] ?? '';
        $ctx['renderingSection'] = $name;

        ob_start();
    }

    /**
     * Stop collecting output for a section and save it.
     *
     * Called from compiled templates:
     *   @endsection
     */
    public function endSection(): void
    {
        $ctx =& $this->currentContext();

        $name = array_pop($ctx['sectionStack']);
        if ($name === null) {
            throw new RuntimeException('No active section to end.');
        }

        $content = (string) ob_get_clean();

        // Store section output
        $ctx['sections'][$name] = $content;

        // Reset "currently rendering" pointers if the stack is empty
        $ctx['renderingSection'] = $ctx['sectionStack'] !== []
            ? $ctx['sectionStack'][array_key_last($ctx['sectionStack'])]
            : null;

        $ctx['parentSectionContent'] = '';
    }

    /**
     * Output a saved section inside a layout.
     *
     * Called from compiled templates:
     *   @yield('content')
     */
    public function yieldSection(string $name, string $default = ''): string
    {
        $ctx = $this->currentContext();
        return $ctx['sections'][$name] ?? $default;
    }

    /**
     * Output the parent content of the current section (used for @parent).
     */
    public function parentSection(): string
    {
        $ctx = $this->currentContext();
        return $ctx['parentSectionContent'] ?? '';
    }

    // ---------------------------------------------------------------------
    // Compilation
    // ---------------------------------------------------------------------

    private function compile(string $view): string
    {
        $sourcePath = $this->findViewFile($view);
        $compiledPath = $this->compiledFilePath($sourcePath);

        $this->ensureCompiledDirectory();

        $sourceMTime = @filemtime($sourcePath) ?: 0;
        $compiledMTime = @filemtime($compiledPath) ?: 0;

        // In local debug, recompile every request (helps avoid Windows mtime quirks)
        $env = (string) config('app.env', 'local');
        $debug = (bool) config('app.debug', false);
        $forceRecompile = ($debug && $env !== 'production');

        $needsRecompile = $forceRecompile
            || !is_file($compiledPath)
            || ($compiledMTime < $sourceMTime);

        if ($needsRecompile) {
            $source = file_get_contents($sourcePath);
            if ($source === false) {
                throw new RuntimeException("Unable to read view: {$sourcePath}");
            }

            $compiled = $this->compiler->compile($source);

            $result = file_put_contents($compiledPath, $compiled, LOCK_EX);
            if ($result === false) {
                throw new RuntimeException("Unable to write compiled view: {$compiledPath}");
            }
        }

        return $compiledPath;
    }

    private function ensureCompiledDirectory(): void
    {
        if (is_dir($this->compiledPath)) {
            return;
        }

        if (!@mkdir($this->compiledPath, 0775, true) && !is_dir($this->compiledPath)) {
            throw new RuntimeException("Unable to create compiled views directory: {$this->compiledPath}");
        }
    }

    private function findViewFile(string $view): string
    {
        $relative = str_replace('.', '/', $view) . '.php';

        foreach ($this->paths as $path) {
            $full = rtrim($path, '/') . '/' . $relative;
            if (is_file($full)) {
                return $full;
            }
        }

        throw new RuntimeException("View not found: {$view}");
    }

    private function compiledFilePath(string $sourcePath): string
    {
        // Include compiler signature so changes in Compiler.php create new compiled files.
        $compilerFile = (new \ReflectionClass($this->compiler))->getFileName();
        $compilerMTime = is_string($compilerFile) ? (@filemtime($compilerFile) ?: 0) : 0;

        $hash = sha1($sourcePath . '|' . (string) $compilerMTime);

        return $this->compiledPath . '/' . $hash . '.php';
    }

    // ---------------------------------------------------------------------
    // Context stack helpers
    // ---------------------------------------------------------------------

    private function pushContext(): void
    {
        $this->contextStack[] = [
            'sections' => [],
            'sectionStack' => [],
            'extends' => null,
            'renderingSection' => null,
            'parentSectionContent' => '',
        ];
    }

    private function popContext(): void
    {
        array_pop($this->contextStack);
    }

    /**
     * @return array{
     *   sections: array<string,string>,
     *   sectionStack: string[],
     *   extends: ?string,
     *   renderingSection: ?string,
     *   parentSectionContent: string
     * }
     */
    private function &currentContext(): array
    {
        $idx = array_key_last($this->contextStack);
        if ($idx === null) {
            throw new RuntimeException('ViewFactory context stack is empty (internal error).');
        }

        return $this->contextStack[$idx];
    }

    private function currentExtends(): ?string
    {
        $ctx = $this->currentContext();
        return $ctx['extends'];
    }

    private function setExtends(?string $view): void
    {
        $ctx =& $this->currentContext();
        $ctx['extends'] = $view;
    }
}
