# Writing an SPG theme template

A theme template is a PHP **body fragment**. SPG runs it once per virtual page, captures its output, and drops that into the page where the theme's `page.php` renders the content. Your header, footer and menus come along automatically.

## Declaring one

Add a header comment to a PHP file in your theme, in the root or one directory deep (`spg/` is a good home):

```php
<?php
/**
 * SPG Template: Product Layout
 */
```

It then appears in **SPG → your set → Template → Theme File**. The name is free — the dropdown shows the header text, not the filename. Child themes override the parent automatically, and the list is rescanned every time you open the SPG editor, so a file you just added shows up immediately.

## What is in scope

| Symbol | Contents |
|---|---|
| `$spg_row` | The data row, keyed by your original column names |
| `$spg_set_id` | The set's ID |
| `$spg_post` | The template post, real or synthetic |
| `spg_field( $key, $default = '' )` | Raw value — you escape it |
| `spg_the_field( $key )` | Echoes the value, escaped for HTML text |

You can also write `{{spg_column}}` directly in your markup. Those are rendered by Twig *after* your file runs, so both styles mix freely.

```php
<?php
/**
 * SPG Template: Product Layout
 */
?>
<article class="product">
    <h1>{{spg_name}}</h1>
    <img src="<?php echo esc_url( spg_field( 'image_url' ) ); ?>" alt="">

    <?php if ( spg_field( 'discount' ) ) : ?>
        <span class="badge">{{spg_discount}}% off</span>
    <?php endif; ?>
</article>
```

## Escaping

`spg_the_field()` escapes for HTML **text**. It is safe between tags and inside a quoted attribute, because it encodes quotes too. It is **not** safe for a URL: it leaves `javascript:` intact, so this is a real hole:

```php
<!-- WRONG -->
<a href="<?php spg_the_field( 'link' ); ?>">
```

Use the raw getter with the right escaper instead:

```php
<a href="<?php echo esc_url( spg_field( 'link' ) ); ?>">
<script>var n = <?php echo wp_json_encode( spg_field( 'name' ) ); ?>;</script>
```

## Three rules

**1. Guard your declarations.** The file is `include`d, not `include_once`d, so it may run more than once in a request. A bare top-level `function` or `class` would then hit `Cannot redeclare`, which PHP does not let anything catch — it takes the whole page down.

```php
if ( ! function_exists( 'my_theme_price_badge' ) ) {
    function my_theme_price_badge( $amount ) { /* ... */ }
}
```

**2. Leave the output buffer as you found it.** SPG captures your output in a buffer. A stray `ob_start()` or an extra `ob_end_clean()` is contained and repaired, but a buffer PHP cannot remove — zlib output compression, or a handler registered without `PHP_OUTPUT_HANDLER_REMOVABLE` — costs the fragment its entire body.

**3. It is a fragment, not a page.** No `get_header()`, no `get_footer()`, no `wp_redirect()`, no `exit`. Avoid loop functions such as `the_post()`: the file is included on the `wp` hook, before the loop runs.

That timing is in your favour elsewhere — `wp` fires before `wp_head()`, so you can load per-template assets from inside the fragment:

```php
wp_enqueue_style( 'my-product-layout', get_stylesheet_directory_uri() . '/spg/product.css' );
```

## Your output is re-parsed as a template

This is the one thing about theme fragments that surprises people, and it cuts both ways.

Twig runs over your file's **output**, not its source. That is what lets you write `{{spg_name}}` in plain markup. It also means anything else your file emits gets parsed too — including the row values you echo.

**Direction one: your own `{{ }}` disappears.** A literal `{{ ... }}` you emit for Alpine, Vue, Handlebars or Angular is consumed by Twig and rendered as an **empty string**, with no error anywhere, because the variable is unknown to it. Wrap those regions:

```
{% verbatim %}
<div x-text="{{ user.name }}"></div>
{% endverbatim %}
```

**Direction two: a data cell becomes template source.** If a spreadsheet cell contains `{{ ... }}` and your fragment echoes it, Twig evaluates it. Escaping does not prevent this — `spg_the_field()` encodes `<` and quotes, but `{` and `}` are ordinary characters.

SPG therefore runs Twig inside a **sandbox**. Only display-oriented tags and filters are permitted (`if`, `for`, `set`, `verbatim`, `apply`; `upper`, `default`, `date`, `number_format`, `join` and similar), and object methods and properties are unreachable. Anything outside that list raises a security error, which SPG catches and degrades to plain placeholder replacement — so a hostile or malformed cell costs you an expression, not the page and not the server.

Without the sandbox, three ordinary-looking columns are enough to run shell commands: `{{ [spg_c]|map(spg_f)|join }}` with `c = id` and `f = system`. Twig accepts a plain string where a callable is expected. If you ever need a filter the sandbox blocks, widen the allowlist in `build_security_policy()` deliberately rather than removing the sandbox.

The same rules apply to the Code Editor source, which additionally warns you on save if it spots non-`spg_` tokens outside a verbatim block.

## When something goes wrong

| Symptom | Cause |
|---|---|
| Page renders but your markup is missing | The fragment threw. Enable `WP_DEBUG` and check the log for `SPG: theme template threw:` |
| Set serves nothing at all | The file no longer resolves. The SPG editor shows the resolved path in green, or the missing one in red |
| Part of your markup vanished silently | A `{{ ... }}` Twig did not recognise. Wrap it in `{% verbatim %}` |
| Whole page dies | Usually `Cannot redeclare` — see rule 1 |
