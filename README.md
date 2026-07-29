# Simplify Pages Generator (SPG)

A powerful, lightweight WordPress plugin designed to dynamically generate virtual pages from external data sources (CSV files or Google Sheets) without polluting your database. Pages are resolved and rendered on the fly, keeping your site fast and free of database bloat.

---

## Key Features

- **Zero Database Bloat**: Generate hundreds or thousands of pages dynamically. No actual posts are created in the database.
- **Multiple Template Sources**:
  - **Code Editor**: Write custom HTML and Twig markup directly inside a secure wp-admin editor (powered by CodeMirror).
  - **Theme File**: Drop PHP/HTML body fragments into your active theme or child theme.
  - **Elementor Template**: Use your Elementor designs as layout templates.
- **Twig Templating & Sandboxing**: Safe template evaluation with a restricted Twig sandbox, allowing easy placeholder interpolation (`{{spg_column_name}}`) while preventing remote code execution (RCE).
- **SEO & Sitemap Support**: Seamless integration with SEO plugins (such as Yoast SEO) and XML sitemaps to ensure search engines index your dynamic pages properly.
- **Google Sheets & CSV Integration**: Fetch data directly from a public Google Sheet URL or uploaded CSV files with transient caching to ensure fast loading times.

---

## Installation & Setup

1. **Upload the Plugin**: Copy the `simplify-pages-generator` folder to your WordPress `wp-content/plugins/` directory.
2. **Install Dependencies**:
   The plugin uses Composer for autoloading and includes vendored dependencies. Run the following command in the plugin root to set up class maps:
   ```bash
   composer dump-autoload
   ```
3. **Activate**: Go to the WordPress Admin Dashboard → **Plugins** and activate **Simplify Pages Generator**.

---

## Configuration

Once activated, navigate to **SPG** in your WordPress sidebar to create your first Page Set:

### 1. Data Source
- Select **CSV File** (upload a file) or **Google Sheet** (provide a public Google Sheet URL).
- Set a **Cache Expiration** limit (e.g., 1 hour) to cache the remote sheet data.

### 2. URL and Metadata Map
- **Slug Format**: Define the URL pattern, e.g., `/products/{product_slug}` where `{product_slug}` is a column name from your data sheet.
- **Title Format**: Set the browser and post title format, e.g., `Buy {product_name} Online`.

### 3. Template Source
Choose how to render your pages:
- **Elementor**: Link your page set to an existing Elementor page template.
- **Code Editor**: Write custom template code.
  - E.g., `<h1>{{spg_title}}</h1><div class="description">{{spg_description}}</div>`
- **Theme File**: Select a template file from your active theme (see below).

---

## Theme-File Templates Guide

To render virtual pages using theme-file fragments:

1. Create a PHP file in your theme (ideally inside a directory like `spg/` or the theme root).
2. Add the following header declaration comment at the top:
   ```php
   <?php
   /**
    * SPG Template: Product Custom Layout
    */
   ```
3. It will immediately appear in **SPG → [Your Set] → Template → Theme File** dropdown.

### Available Variables & Helpers
The following elements are injected into the scope of your theme template:

- `$spg_row`: The raw data row array, keyed by your spreadsheet columns.
- `$spg_set_id`: The ID of the current SPG set.
- `spg_field( $key, $default = '' )`: Retrieves the raw value for a given column. Always escape this manually based on context:
  ```php
  <a href="<?php echo esc_url( spg_field('product_link') ); ?>">
  ```
- `spg_the_field( $key )`: Echoes the column value, automatically escaped for HTML text.
- `{{spg_column_name}}`: You can also write Twig placeholders in plain HTML markup. Twig parses the output of your theme template.

---

## Security & Twig Sandboxing

To prevent template injection vulnerabilities, the Twig engine runs within a **sandbox**. 
- Allowed Twig tags: `if`, `for`, `set`, `verbatim`, `apply`.
- Allowed Twig filters: `upper`, `lower`, `default`, `date`, `number_format`, `join`, etc.
- Object method/property access is disabled.
- In the Code Editor, a save-time scan warns you if it detects non-`spg_` tokens outside a verbatim block.

---

## Development & Testing

This project includes isolated PHPUnit testing tools. Tests do not require a live WordPress database.

### Running Tests

1. Navigate to the unit test directory:
   ```bash
   cd tools/phpunit
   ```
2. Install test dependencies:
   ```bash
   composer install
   ```
3. Run the test suite from the plugin root:
   ```bash
   tools/phpunit/vendor/bin/phpunit
   ```

---

## License

This project is licensed under the GPL-2.0+ License. See the LICENSE files or headers for more details.
