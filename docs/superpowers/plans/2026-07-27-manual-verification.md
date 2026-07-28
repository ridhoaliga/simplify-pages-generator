# Manual verification: code & theme-file template sources

Run against the local Herd site (`/Users/ridho/Herd/v2.ashley`, `https://v2.ashley.test`). The 66 automated tests cover the pure logic; everything below needs a real WordPress and is not covered by them.

The site is already at `gmt_offset: 7` (UTC+7), which is what the timezone items below need — leave it that way.

## Regression — existing behaviour must be untouched

**Verified 2026-07-28 against the live "Nearby Project" set (800 rows, Elementor template page 12055). No site data was modified.**

- [x] An existing Elementor set renders exactly as before — `/nearby/hotel-dekat-abdul-muis/` and `/nearby/hotel-dekat-amaroossa-cosmo/` both 200, with `{{spg_slug}}` substituted 4× in each body
- [x] Backward compatibility holds — the set has no `template_source` key and `SPG_Template_Renderer::get_source()` resolves it to `elementor`, `uses_synthetic_post()` to `false`, and `resolve_template_post()` to the real post 12055
- [x] SEO title and description are correct — `<title>Nearby Page</title>` with no meta description is right here, because the template page's own title carries no placeholder and it has no excerpt
- [x] No `{{spg_` tokens leak into the rendered page, and no PHP warning/notice/fatal appears in the output
- [x] An unknown slug still 404s (`/nearby/definitely-not-a-real-slug/`)
- [x] The template page itself is still reachable, matching its `hide_template_page: 0`
- [x] Its sitemap still lists every URL — `/sitemap-nearby.xml` returns 800 `<loc>` entries, valid XML per `xmllint`
- [x] Sitemap `<lastmod>` is `2026-07-21T17:16:33+00:00`, exactly the value derived from post 12055's `post_modified_gmt` — not the current time

Still to check by hand:

- [ ] Elementor SPG visibility conditions still hide and show per row
- [ ] A set whose `template_page` points at a **deleted** page still 404s rather than rendering something odd

## Setting up for the rest

The remaining sections need test sets, which do not exist yet. Back the option up first so you can restore it exactly:

```bash
cd /Users/ridho/Herd/v2.ashley
wp option get spg_settings --format=json > ~/spg_settings.backup.json
```

Add a code-source set alongside the production one (index 1 keeps set 0 untouched):

```bash
wp eval '
$s = get_option("spg_settings", array());
$s[1] = array(
    "set_name"        => "TEST code source",
    "source_type"     => $s[0]["source_type"],
    "gsheet_url"      => $s[0]["gsheet_url"],
    "entity_type"     => "page",
    "template_source" => "code",
    "template_page"   => 0,
    "code_template"   => "<article><h1>{{spg_title}}</h1><p>slug: {{spg_slug}}</p></article>",
    "virtual_title"   => "TEST {{spg_title}}",
    "virtual_excerpt" => "Meta for {{spg_slug}}",
    "url_format"      => "/spgtest/{{spg_slug}}",
    "sync_frequency"  => "live",
    "last_updated"    => current_time("mysql"),
    "date_created"    => current_time("mysql"),
);
update_option("spg_settings", $s);
flush_rewrite_rules();
echo "added set 1\n";
'
```

For the theme-file section, drop a fragment into the active theme:

```bash
mkdir -p wp-content/themes/ashley/spg
cat > wp-content/themes/ashley/spg/test-layout.php <<'EOF'
<?php
/**
 * SPG Template: Test Layout
 */
?>
<article data-set="<?php echo (int) $spg_set_id; ?>">
    <h1>{{spg_title}}</h1>
    <p class="city"><?php spg_the_field( 'slug' ); ?></p>
</article>
EOF
```

**When you are done, restore the site:**

```bash
cd /Users/ridho/Herd/v2.ashley
wp eval '$j = file_get_contents(getenv("HOME")."/spg_settings.backup.json"); update_option("spg_settings", json_decode($j, true)); flush_rewrite_rules(); echo "restored\n";'
rm -rf wp-content/themes/ashley/spg
```

## Code Editor source

- [ ] Setting Template Source to Code Editor reveals the code field with syntax highlighting
- [ ] Disabling syntax highlighting in your user profile degrades it to a plain textarea rather than breaking the page
- [ ] Saving `<?php echo 1; ?><p>{{spg_name}}</p>` strips the PHP tags but keeps the markup
- [ ] Saving a bare `<? echo 1;` also strips it
- [ ] The generated page renders inside the theme layout, with header and footer present
- [ ] `{{spg_column}}` is substituted per row
- [ ] A shortcode in the template is executed
- [ ] Hand-written markup is **not** broken up by stray `<p>` / `<br>`
- [ ] A sidebar widget on the same page still has its paragraphs — this is the `wpautop` restore working
- [ ] A block-level shortcode in another post on that same page is not left wrapped in a stray `<p>` — this is the `shortcode_unautop` re-ordering working
- [ ] Saving a template containing `{{ user.name }}` raises the warning notice
- [ ] Wrapping it in `{% verbatim %}` clears the warning and the markup survives to the page
- [ ] Saving an empty template raises the "will not serve any pages" notice, and the set indeed serves nothing

## Theme File source

- [ ] A theme file with `/* SPG Template: ... */` appears in the dropdown
- [ ] A file added **without** switching themes appears immediately, no 24h wait
- [ ] The resolved absolute path is shown in green
- [ ] Deleting the file turns the path red and the set stops serving
- [ ] `$spg_row`, `$spg_set_id` and `$spg_post` are all populated
- [ ] `spg_the_field()` escapes; `spg_field()` returns raw
- [ ] `wp_enqueue_style()` called inside the fragment actually loads on the page
- [ ] A child theme copy overrides the parent version
- [ ] A fragment that throws costs only its own body — the page still renders
- [ ] A fragment with a **syntax error** also only costs its own body (this is a catchable `ParseError`, contrary to what the spec originally claimed)
- [ ] A fragment declaring an unguarded top-level function survives a single render (it only breaks on a second include in one request)
- [ ] A fragment with a stray `ob_start()` does not swallow the rest of the page

## No Template Page

- [ ] Clearing Template Page reveals Page Title and Meta Description
- [ ] Saving with an empty Page Title raises the required-field notice
- [ ] `{{spg_column}}` works in both metadata fields
- [ ] `<title>` and `<meta name="description">` are correct in page source
- [ ] With Yoast (or Rank Math / AIOSEO) active, the title and description still come from the set rather than coming out empty
- [ ] Sitemap `<lastmod>` reflects the set's `last_updated`, not the current time
- [ ] That `<lastmod>` is correct **in GMT** — on a UTC+7 site it should be seven hours behind the local save time, not equal to it
- [ ] The set's pages appear in site search when Include in search is on (title match only, since a synthetic post has no content)

## Admin UI

- [ ] Template Page now lives in the Template postbox; Project Settings → General shows only Entity Type
- [ ] Switching Template Source shows and hides the right rows
- [ ] The Edit Page button still appears and links correctly once a page is chosen
- [ ] Changing Entity Type still reloads the Template Page list over AJAX
- [ ] The metadata rows appear only when the source is not Elementor **and** no page is selected
- [ ] Saving a code template containing `</textarea>` does not break the form on reload
