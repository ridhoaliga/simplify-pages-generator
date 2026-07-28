# Manual verification: code & theme-file template sources

Run against the local Herd site (`/Users/ridho/Herd/v2.ashley`). The 66 automated tests cover the pure logic; everything below needs a real WordPress and is not covered by them.

Set the site timezone to something other than UTC first (Settings → General → Asia/Jakarta). Several items only fail on a non-UTC site.

## Regression — existing behaviour must be untouched

These matter most: real sites are running Elementor sets today.

- [ ] An existing Elementor set renders exactly as before
- [ ] Its SEO title and description are unchanged (view source, compare against a pre-branch screenshot)
- [ ] Its sitemap still lists every URL
- [ ] Elementor SPG visibility conditions still hide and show per row
- [ ] A set whose `template_page` points at a **deleted** page still 404s rather than rendering something odd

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
