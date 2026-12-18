=== Shop Explorer - AI Inventory Management | Complete Store Management Solution for WooCommerce ===
Contributors: wpazleen
Tags: woocommerce dashboard, bulk edit products, order management, inventory management, shipment tracking
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.11.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

WooCommerce dashboard to bulk edit products and orders, track inventory and shipments, print invoices and packing slips, and get AI sales insights.

== Description ==

Shop Explorer is a WooCommerce dashboard that puts product bulk editing, order management, inventory, customers, coupons, invoices, packing slips and shipment tracking on one screen. Instead of jumping between the stock WooCommerce pages and five separate add-ons, you filter, edit and ship from a single place.

**Shop Explorer is the WooCommerce store dashboard that bulk edits products and orders, prints invoices and packing slips, and tracks shipments, with built-in AI insights.**

https://youtu.be/_wX8o4YVMJk

Most WooCommerce admin tools cover one slice of the job. Smart Manager and Bulky are good spreadsheet-style bulk editors, BrikPanel is an all-in-one admin with cart recovery, and Advanced Shipment Tracking handles tracking numbers. Shop Explorer combines bulk editing, order and customer management, PDF invoices, packing slips, tracking for 170+ couriers, RFM customer analytics and bring-your-own-key AI in one dashboard.

[Shop Explorer website](https://wpazleen.com/plugins/shop-explorer/) | [Documentation](https://wpazleen.com/docs/) | [Support forum](https://wpazleen.com/support/?plugin=shop-explorer)

= What you can do with it =

* Bulk edit prices, stock, categories, tags, status and variations across thousands of products, with a threshold check before anything is written.
* Update order statuses in bulk, process refunds, edit billing and shipping details, and export orders to CSV.
* Generate PDF invoices from 6 templates and print order sheets and packing slips in A4 or US Letter.
* Add tracking numbers for 170+ couriers and give customers a self-serve tracking page with no login.
* Sort customers into 10 RFM segments, see lifetime value and cohort retention, and send a segment straight to a coupon batch.
* Ask your own AI provider (OpenAI, Gemini, Claude, DeepSeek or OpenRouter) to write product copy or explain your revenue trends.

== WooCommerce Dashboard and Sales Analytics ==

The dashboard loads with your existing WooCommerce data on activation. There is nothing to import.

* Revenue by day, week or month, plus Total Orders, Revenue and Average Order Value (AOV) cards with period-over-period growth.
* A Revenue vs Orders chart that overlays both curves, so you can spot weeks where order volume rose but revenue did not.
* Top products by revenue and units sold, new vs returning customers, and order rates (processing, completed, refunded).
* Conversion funnel (add to cart, checkout, purchase), cart interaction events per product, and incomplete checkout tracking.
* Low stock widget, recent orders, and an order locations globe that shows where orders come from.
* Date filters for today, yesterday, last 7, 15 or 30 days, or a custom range.
* An AI Revenue Analysis panel that writes plain-language notes on trends and conversion opportunities.

== Bulk Edit WooCommerce Products and Variations ==

The bulk editor replaces the limited built-in WooCommerce bulk edit screen.

* Change regular or sale prices by a set value or a percentage increase or decrease.
* Set stock quantities, fix stock status, and clear low-stock problems in one pass.
* Assign categories, tags and brands, toggle featured, and publish, draft or privatize products.
* Edit variation prices, stock and attributes at scale, and generate variations from attribute combinations.
* Edit fields such as slug, catalog visibility, virtual, downloadable, sale dates, tax class, backorders, low-stock threshold, dimensions, external URL, purchase note and menu order.
* Add or delete custom fields (meta) across all selected products and show any custom field as a column.
* Track Cost of Goods Sold in a dedicated COGS field next to the selling price.
* Filter by type, price range, stock, category, tag, attribute, featured or on-sale status; search by name, SKU or description.

Working in the list is quick. Click a price or stock cell to edit it inline, change status from a dropdown, and keep your selection while you move between pages. The first page loads immediately and the rest load in the background, so paging feels instant. Wide tables can be scrolled by dragging.

== WooCommerce Order Management ==

* Filter orders by status, date range, total, item count, customer name, email or phone, payment method and product.
* Change one order's status from its row, or move hundreds of orders in a single bulk action.
* Create new orders and edit existing ones from the dashboard, including billing and shipping company, shipping phone, real payment gateways, custom order statuses and a Copy Billing to Shipping option.
* Open a full detail panel with customer, payment, shipping, line items, notes and refunds.
* Process a refund with an amount and reason directly from the order view.
* Add, edit or delete order notes, as private notes or notes the customer can see.
* Use the Bulk Order Editor for shared changes across many orders, or switch to per-row mode for individual edits.
* Export orders to CSV with the fields you choose, and send notification emails to multiple customers at once.

== PDF Invoices, Order Sheets and Packing Slips ==

Shop Explorer creates PDF invoices without a separate invoice plugin.

* Six invoice templates: Minimal, Modern, Classic, Corporate, Premium and Elegant.
* Your logo, company name, tagline, address, phone, email, website and tax ID, with custom colors per template.
* Toggle columns (SKU, image, attributes, tax, discount) and sections (tax breakdown, shipping, discount, customer note, payment method).
* Custom invoice numbering with prefix, start number and padding.
* Automatic generation on the order statuses you pick, attachment to WooCommerce order emails, and an admin download button on the order edit page.
* Customers can download their own invoice from the My Account page.
* Generated PDFs are cached and only rebuilt when settings change.

For the warehouse there are two print documents. The Order Sheet is a pick-and-pack list with SKU, thumbnail, variation attributes, customer note, tracking, payment and shipping method. The Packing Slip keeps prices off the packing table by default and adds your own footer message. Both use the store details from your invoice settings, show a live preview, and print in A4 or US Letter from the order list, the order details page, or in bulk.

== Shipment Tracking with a Customer Tracking Page ==

* Choose from 170+ couriers, including DHL, FedEx, UPS, USPS, Royal Mail, Aramex, India Post and Bangladesh Post. Search by name or country.
* The tracking link is built from the carrier and tracking number, so there is no URL to paste.
* Add tracking from the order list, the order editor or the order details page.
* Show a tracking block in the WooCommerce customer order email and on the customer's View Order page (each can be switched off).
* Write your own tracking message using {carrier}, {tracking_number}, {tracking_url}, {ship_date} and {status} placeholders, with a live preview.
* A public tracking page at /shop-explorer-dashboard/#/track lets customers enter their order ID and billing email to see carrier, tracking number and a link to the courier site.
* If Advanced Shipment Tracking (AST) is active, Shop Explorer writes tracking through AST and hides its own duplicate block.
* Works with High-Performance Order Storage (HPOS) and legacy post storage.

== Customer Management and RFM Segmentation ==

Shop Explorer keeps a customer database next to your orders and products.

* Customer profiles with lifetime value (CLV), purchase history, registration and last-order dates, refund totals, internal notes and order notes from all of that customer's orders.
* A quick-view card with orders, total spent and average order value, plus billing and shipping addresses.
* Seven automatic tags with adjustable thresholds: VIP, Loyal, New, Big Spender, Frequent, At Risk and Inactive. You can also add manual tags and filter by any tag.
* Change a customer's WordPress or Shop Explorer role from the list.

The Customer Analytics page scores every customer on Recency, Frequency and Monetary value and places them in one of 10 segments: Champions, Loyal Customers, Potential Loyalists, New Customers, Promising, Need Attention, About to Sleep, At Risk, Can't Lose and Lost. Each segment card shows count, revenue share, average spend and average recency. You also get an LTV distribution histogram, a Pareto view of how much revenue your top 20% of customers bring in, a Champions table with a predicted next order date, and a cohort retention heatmap for 6, 12 or 24 months. Test or admin accounts can be excluded, and both the metrics and the cohort matrix export to CSV.

== Coupon Management and Bulk Coupon Codes ==

* Coupon list with All, Published, Drafts and Expired tabs, filters by discount type, and sorting by usage or amount.
* Create or edit coupons in a side drawer with discount type, amount, expiry, usage limits, minimum and maximum spend, sale item exclusion and product or category restrictions.
* Duplicate a coupon or copy its code with one click.
* Generate up to 100 unique codes at once with a prefix, amount, validity window and per-code usage limit.
* Label a batch with a customer segment such as At Risk or VIP, or open the coupon drawer pre-filled from any RFM segment card.
* Bulk publish, draft, extend expiry by 30 days, trash or delete.

== AI Product Descriptions and Revenue Insights ==

AI features use your own API key and the provider you choose: Google Gemini, OpenAI, Anthropic Claude, DeepSeek or OpenRouter.

* The AI Content Generator drafts product names, descriptions, pricing, SKUs and stock levels from one prompt.
* An AI Generate button appears in the Product Editor and Order Editor when AI is enabled.
* AI Revenue Analysis turns your sales data into written notes on trends, growth and conversion ideas.
* Pick the model, set temperature and max tokens, and test the connection before use.
* API keys are stored in your WordPress database and masked in the settings screen, so the full key is not sent back to the browser.

== Expenses, Reviews, Roles and Notifications ==

Expense Manager records operating costs by category (Operating, Marketing, Inventory, Shipping, Software, Salaries, Other), supports recurring expenses, shows totals on the dashboard and exports to CSV.

Review Management lets you approve, reject, spam, trash and reply to product reviews, filter by status, rating or verified purchase, and act on several reviews at once.

Roles and Permissions adds five roles (Store Owner, Store Manager, Product Manager, Fulfillment Staff, Accountant) built on 18 capabilities. You can customize any built-in role, reset it to defaults, or create your own. Menu items a user cannot access are hidden, direct URLs show a permission message, and staff can be sent to the right dashboard after login. Fulfillment Staff, Product Managers and Accountants work from the front-end dashboard at /shop-explorer-dashboard/ without wp-admin access.

Notifications include on-screen toasts and an optional sound for new orders, plus email alerts for bulk operation results and errors.

== Safe Bulk Editing for Large Catalogs ==

* A threshold limit sets the most records one operation can change, with a confirmation step before writing.
* A validation check runs before any bulk change reaches the database.
* Batches are configurable (default 5,000 products) and built for catalogs of 50,000+ products.
* Live progress bars show success and failure counts, and you can cancel mid-run.

== Compatibility ==

* Simple, Variable, Grouped and External/Affiliate products.
* Standard and custom WooCommerce order statuses.
* High-Performance Order Storage (HPOS).
* WordPress Multisite.
* The admin dashboard does not load on your storefront. The only customer-facing parts are the optional tracking page, the front-end staff dashboard, and the invoice and tracking blocks in My Account and emails.

== Installation ==

= Requirements =

* WordPress 6.7 or higher
* WooCommerce 8.0 or higher, installed and active
* PHP 7.4 or higher (PHP 8.x recommended)

= Automatic installation =

1. In your WordPress admin, go to Plugins > Add New.
2. Search for "Shop Explorer".
3. Click Install Now, then Activate.

= Manual installation =

1. Download the plugin .zip from WordPress.org.
2. Go to Plugins > Add New > Upload Plugin.
3. Upload the .zip, click Install Now, then Activate.

= Initial setup =

1. Click Shop Explorer in the admin sidebar. The dashboard loads with your WooCommerce data.
2. Use the top navigation to move between Dashboard, Products, Orders and Customers.
3. Open Settings to adjust batch size, thresholds and notifications.
4. Optional: add your company details under Settings > Invoices, and an AI provider key under Settings > AI Integration.

== External Services ==

Shop Explorer only contacts an external service when an administrator enables the related feature or opens the related screen.

**Freemius SDK (account, licensing and update services)**

* Purpose: the plugin bundles the Freemius SDK for account connection, license and update handling, and its opt-in and contact screens.
* Data sent: if you opt in, basic site and user details such as site URL, WordPress and plugin versions, and admin name and email, as described by Freemius. Nothing is sent until you opt in or use a Freemius screen.
* When it connects: when an administrator opts in, opens the Freemius account or contact screens, or when the SDK checks for updates.
* Service URL: https://freemius.com/ (API: https://api.freemius.com/)
* Terms of Service: https://freemius.com/terms/
* Privacy Policy: https://freemius.com/privacy/

**WPAzleen modal settings API**

* Purpose: loads the text and display settings for a dialog shown in the Shop Explorer admin screen.
* Data sent: only the request itself (a configuration ID). No store, customer or form data is sent.
* When it connects: when that dialog opens in the plugin admin area.
* Service URL: https://wpazleen.com/wp-json/wpx/v1/premium-modal-settings
* Privacy Policy: https://wpazleen.com/privacy-policy

**Google Fonts (No longer used)**

As of version 1.10.0, Shop Explorer self-hosts its typography assets locally inside the plugin and does not contact external font CDNs.

**YouTube (Privacy-Enhanced Video Facade)**

* Purpose: plays the optional Shop Explorer quick-tour walkthrough video in the Setup Wizard and Get Started screen.
* Data sent: none until you explicitly click the video preview button; clicking loads an embedded player from `https://www.youtube-nocookie.com/`.
* When it connects: only after a store administrator clicks the play button on the video facade.
* Service URL: https://www.youtube-nocookie.com/
* Terms of Service: https://www.youtube.com/t/terms
* Privacy Policy: https://policies.google.com/privacy

**AI providers (only the one you choose)**

* Purpose: generate product content and revenue analysis.
* Data sent: your prompt text, and for revenue analysis, the store sales figures being analyzed, along with your API key for authentication.
* When it connects: only after you add an API key and click an AI action (generate content, run revenue analysis or test the connection).
* Endpoints: https://api.openai.com/v1/chat/completions (OpenAI), https://api.deepseek.com/v1/chat/completions (DeepSeek), https://generativelanguage.googleapis.com/v1beta/models/ (Google Gemini), https://api.anthropic.com/v1/messages (Anthropic Claude), https://openrouter.ai/api/v1/chat/completions (OpenRouter).
* OpenAI terms: https://openai.com/policies/terms-of-use and privacy: https://openai.com/policies/privacy-policy
* Google Gemini terms: https://ai.google.dev/gemini-api/terms and privacy: https://policies.google.com/privacy
* Anthropic terms: https://www.anthropic.com/legal/commercial-terms and privacy: https://www.anthropic.com/legal/privacy
* DeepSeek terms: https://cdn.deepseek.com/policies/en-US/deepseek-terms-of-use.html and privacy: https://cdn.deepseek.com/policies/en-US/deepseek-privacy-policy.html
* OpenRouter terms: https://openrouter.ai/terms and privacy: https://openrouter.ai/privacy

The same links are listed in the plugin's Privacy section.

== Source Code ==

The source for all compiled and minified JavaScript and CSS is public on GitHub:

https://github.com/wpazleen/shop-explorer

Build steps:

1. Clone the repository.
2. Run `npm install` in the root.
3. Run `npm run build` to compile the JavaScript and CSS.
4. Compiled files are written to `/build`.

The React admin app source is in `src/` and is built with @wordpress/scripts (`npm run build`).

Bug reports and pull requests are welcome.

== Frequently Asked Questions ==

= What does Shop Explorer do? =

Shop Explorer is a WooCommerce dashboard for running a store from one screen. It bulk edits products and orders, manages customers and coupons, prints invoices and packing slips, tracks shipments and shows sales analytics. AI tools for product copy and revenue analysis are built in.

= Which WooCommerce versions does it need? =

Shop Explorer needs WordPress 6.7 or higher, PHP 7.4 or higher and WooCommerce 8.0 or higher. It works with High-Performance Order Storage and legacy post storage.

= Where is the dashboard? =

Click Shop Explorer in the WordPress admin sidebar. Staff roles without wp-admin access use the front-end dashboard at /shop-explorer-dashboard/.

= How is Shop Explorer different from other WooCommerce dashboard plugins? =

Shop Explorer bulk edits products and orders, prints invoices and packing slips, and tracks shipments in one dashboard with AI insights. Most alternatives cover one part: Smart Manager and Bulky focus on spreadsheet editing, Advanced Shipment Tracking on tracking numbers, and invoice plugins on PDFs. Shop Explorer also adds RFM segmentation and customer lifetime value.

= How is Shop Explorer different from BrikPanel or Smart Manager? =

BrikPanel is a strong all-in-one admin with abandoned cart recovery and Google Sheets sync. Smart Manager is a mature spreadsheet editor that can edit almost any post type. Shop Explorer adds PDF invoices, packing slips, 170+ courier tracking and bring-your-own-key AI to bulk editing and order management.

= How do I bulk edit WooCommerce products? =

Open Shop Explorer > Products, filter or search for the products you need, select them and choose an action such as price, stock, category or status. The threshold check and validation run before anything is saved, and a progress bar shows results live.

= Can I bulk edit product variations? =

Yes. Variation prices, stock and attributes can be updated in bulk, and you can generate new variations from attribute combinations.

= Is it safe to bulk edit thousands of products? =

Yes. You set the maximum number of records one operation may change, confirm before it runs, and a validation check catches errors before writing. Batches are processed in chunks and you can cancel at any time.

= Can I manage WooCommerce inventory and stock with it? =

Yes. You can set stock quantities, fix stock status and handle low-stock items in bulk, edit stock inline from the product list, and watch the low stock widget on the dashboard. A COGS field lets you record product cost next to price.

= How does shipment tracking work? =

Open an order, pick one of 170+ couriers and enter the tracking number. The tracking link is built for you and can appear in the customer order email and on the View Order page. Customers can also check their parcel at /shop-explorer-dashboard/#/track with their order ID and billing email.

= Does it work with Advanced Shipment Tracking? =

Yes. When AST is active, Shop Explorer saves tracking through AST and hides its own duplicate block, so customers see tracking once.

= Can I print packing slips and invoices? =

Yes. You get PDF invoices with six templates, an Order Sheet for picking, and a Packing Slip that hides prices by default. Documents print in A4 or US Letter, one at a time or in bulk.

= What is RFM segmentation? =

RFM scores each customer on Recency, Frequency and Monetary value. Shop Explorer places every customer in one of 10 segments, such as Champions, At Risk or Lost, and lets you open a segment and create a coupon batch for it.

= Which AI providers can I use? =

Google Gemini, OpenAI, Anthropic Claude, DeepSeek and OpenRouter. You add your own API key, pick a model and test the connection under Settings > AI Integration.

= Is Shop Explorer compatible with HPOS? =

Yes. Orders and tracking data use standard WooCommerce CRUD methods and work with both High-Performance Order Storage and legacy post storage.

= Does it work with WordPress Multisite? =

Yes. Shop Explorer runs on Multisite the same way it runs on a single site.

= Will Shop Explorer slow down my store? =

No. The dashboard runs in the admin and does not load on your storefront pages. Admin screens use pagination and background loading, so large stores stay responsive.

= Does it work with my theme or page builder? =

Yes. The admin dashboard does not touch your theme or page builder templates. The only customer-facing parts are the optional tracking page and the invoice and tracking blocks in My Account and emails.

= Does Shop Explorer send my store data anywhere? =

Products, orders and customers stay in your WordPress database. Store data is sent out only when you run an AI feature, and then only to the provider you picked. Fonts and map datasets are bundled locally. Optional video tutorials load only when clicked, and the Freemius SDK contacts Freemius only if you opt in. Each service and its privacy terms are listed under External Services.

= Can staff use it without full admin access? =

Yes. Five built-in roles, plus custom roles, control what each person sees. Fulfillment Staff, Product Managers and Accountants work from the front-end dashboard at /shop-explorer-dashboard/ without entering wp-admin.

= What can I export to CSV? =

Products, orders, customers (with CLV and tags), expenses, analytics data, customer metrics and the cohort retention matrix. Order exports let you choose the fields.

= My AI features are not responding. What should I check? =

Check that a valid API key is saved under Settings > AI Integration and that it has quota left. Use the Test connection button. If the key is fine, ask your host whether outbound HTTPS requests to the provider are blocked.

= Where can I get support? =

Support is in the [WordPress.org support forum](https://wordpress.org/support/plugin/shop-explorer/) and at [wpazleen.com/support](https://wpazleen.com/support/). To report a bug, post in the forum with the steps you took and any error message.

== Screenshots ==

1. WooCommerce dashboard with revenue charts, order counts, average order value and top products on one screen.
2. Order management list with bulk status updates, advanced filters and CSV export.
3. Bulk edit WooCommerce products with threshold controls and live progress tracking.
4. Customer management with lifetime value and full purchase history for each customer.
5. Sales analytics charts for daily revenue, orders and average order value.
6. Bulk operations panel with progress bars and operation logs.
7. Responsive layout for managing the store from a tablet or phone.
8. Settings for batch size, thresholds, export fields and notifications.

== Changelog ==

= 1.11.0 – 2026-12-18 =

* **New:** MCP server to manage your store from AI apps like Claude, ChatGPT, Cursor, and VS Code.
* **New:** 64 MCP tools for orders, products, stock, customers, coupons, reports, invoices, shipping, expenses, settings, and AI.
* **New:** Secure MCP authentication with OAuth, personal tokens, access scopes, activity logs, and self-test.
* **New:** MCP tool groups and sensitive access policies, with sensitive access disabled by default.
* **New:** Automatic low-stock, out-of-stock, and back-in-stock alerts.
* **New:** 4 invoice templates: Studio, Aurora, Swiss Ledger, and Noir.
* **New:** 6 order printing templates: Standard, Modern, Warehouse Bold, Compact, Elegant, and Shipping Label.
* **New:** Pro MCP tools for gift cards, store credit, and points.
* **Improved:** Redesigned invoice templates with accurate previews, consistent invoice numbers and dates, and cleaner customer notes.
* **Improved:** Pro templates can now be previewed even when locked.
* **Fix:** Fixed invoice and print layouts overflowing onto a second page.
* **Fix:** Fixed invoice templates and settings not applying across all print screens.
* **Fix:** Fixed Pro badges showing while Pro is active.

= 1.10.0 – 2026-12-09 =

* **New:** Redesigned Setup Wizard and Product Editor with live previews, quick setup, drag-and-drop images, and keyboard shortcuts.
* **New:** Advanced Variable Product Builder with bulk editing, SKU generation, and quick Size/Color setup.
* **New:** AI Product and Order Assistants for product generation, order analysis, and action suggestions.
* **New:** Multiple AI API keys with testing, automatic rotation, and rate-limit handling.
* **New:** Live AI model loading for Gemini, OpenAI, Claude, DeepSeek, and OpenRouter, with custom model support.
* **New:** Global Order Distribution with country-wise revenue, orders, and an interactive globe.
* **New:** Pro settings for Gift Cards, Store Credit, and Points & Rewards.
* **New:** AI provider brand icons.
* **Improved:** Customer profiles, store credit history, and order summaries.
* **Improved:** Cleaner, borderless UI with better dark mode and reorganized AI settings.
* **Improved:** Automatically replaces retired AI models with recommended alternatives.
* **Improved:** Faster Products and Orders pages with skeleton loading.
* **Improved:** Custom Reports templates and theme-based checkbox and radio styling.
* Updated the Freemius SDK, added WordPress 7.2 compatibility, and made several minor improvements.
* **Fix:** Fixed critical errors when saving products with duplicate SKUs and incomplete Gemini responses.
* **Fix:** Fixed missing customer icons, overlapping order sidebar cards, and incorrect customer order item counts.
* **Fix:** Fixed page loading issues after plugin updates and Analytics empty-state issues.
* **Fix:** Fixed PHP notices on the Setup page and improved setup restart behavior.

A full version history is available in changelog.txt.
