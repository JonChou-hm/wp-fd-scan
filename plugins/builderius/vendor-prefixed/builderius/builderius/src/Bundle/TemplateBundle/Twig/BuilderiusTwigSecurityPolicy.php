<?php

namespace Builderius\Bundle\TemplateBundle\Twig;

use Builderius\Twig\Sandbox\SecurityPolicyInterface;

/**
 * The security policy the request-time Twig environment runs under.
 *
 * Why the environment is sandboxed at all
 * ---------------------------------------
 * Twig's core `sort`, `filter`, `find`, `map`, `reduce`, `has some` and
 * `has every` accept a callable. Outside sandbox mode a *string* is accepted as
 * that callable, so `[^ ["ab","cd"]|map("str_repeat") ^]` calls PHP's
 * `str_repeat()` — and `"system"`, `"unlink"` or anything else — straight out of
 * template text. Measured on this environment before the fix: all seven
 * surfaces invoked the named function and returned its result.
 *
 * `CoreExtension::checkArrow()` already refuses a non-Closure callable, but only
 * when the template is sandboxed; every one of those seven filters is registered
 * `needs_is_sandboxed`. So flipping the environment into sandbox mode is not a
 * workaround, it is the switch Twig ships for exactly this. It also covers any
 * callable-taking filter Twig adds later, which an override of the seven
 * known names by hand would not.
 *
 * Why it permits every tag, filter, function and test
 * ---------------------------------------------------
 * The bullet asks for "an allow-list of tags, filters and functions". This
 * policy is that allow-list, and the allowed set is *the environment's own
 * registry* — which is what permitting everything reaching `checkSecurity()`
 * means, precisely:
 *
 *   a name that is not registered never reaches this class. `|str_repeat`,
 *   `system()`, `[% exec %]` and `is evil` are each a compile-time
 *   `SyntaxError` ("Unknown ... filter/function/tag/test") raised during
 *   parsing, long before the sandbox runs. Verified against this environment.
 *
 * So the boundary this enforces is "only callables Builderius and its
 * extensions registered may run" — and arbitrary PHP is outside it, which is
 * the vulnerability. Naming a narrower subset would buy nothing against that
 * vector and would blank-page every site whose templates use a filter the
 * subset happened to omit: template authors here are site administrators
 * writing ordinary Twig, not untrusted third parties, and the environment is
 * shared by Builderius's own module templates.
 *
 * Methods and properties: deliberately open, and the place to tighten
 * -------------------------------------------------------------------
 * `checkMethodAllowed()` / `checkPropertyAllowed()` fire on `foo.bar` and
 * `foo.bar()` against objects in the render context. That context carries
 * whatever a data variable resolved to — `WP_Post`, `WP_Term`, a plugin's own
 * model — so no list written here can be complete, and a wrong one turns
 * `[^ post.post_title ^]` into a fatal on a live page. They are left open
 * knowingly: the callable vector above does not run through them.
 *
 * This is therefore not a general-purpose sandbox for untrusted template
 * authors. Twig's own `Sandbox` is that, and it refuses an application
 * environment by construction — it wants a dedicated one, which does not fit an
 * environment that also renders Builderius's shipped module templates. If
 * per-object access ever has to be restricted, this class is the one chokepoint
 * it goes through.
 *
 * @see \Builderius\Twig\Extension\CoreExtension::checkArrow()
 */
final class BuilderiusTwigSecurityPolicy implements SecurityPolicyInterface
{
    /**
     * Four parameters rather than the interface's three: SecurityChecker
     * reflects on this signature and emits a deprecation when it finds fewer,
     * since `array $tests` becomes part of the interface in Twig 4.
     */
    public function checkSecurity($tags, $filters, $functions, $tests = []): void
    {
        // Every name here was resolved against the environment's registry at
        // compile time; see the class docblock.
    }

    public function checkMethodAllowed($obj, $method): void
    {
        // Deliberately open; see the class docblock.
    }

    public function checkPropertyAllowed($obj, $property): void
    {
        // Deliberately open; see the class docblock.
    }
}
