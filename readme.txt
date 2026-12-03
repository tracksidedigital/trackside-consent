=== Trackside Consent ===
Version: 1.3.2

Cookie banner + Google Consent Mode v2 for sites using Google Tag Manager.

== Install on a site ==
1. Plugins > Add New > Upload, choose trackside-consent.zip, activate.
2. If GTM4WP is installed, leave its Consent Mode integration OFF (the plugin warns you if it's on).
3. Add a footer link with URL  #cookie-settings  so visitors can change their choice.
4. Make sure the privacy policy lives at /policies/privacy-policy/, or set policy_url in the filter below.

== GTM setup (once per container) ==
- Admin > Container Settings: tick "Enable consent overview".
- Google tag / GA4 tags: built-in consent checks handle analytics_storage automatically.
- Non-Google tags (Meta pixel etc.): set "Require additional consent" for ad_storage,
  or fire them on the custom event  tsc_consent_update  with tsc_marketing = granted.
- Test with Tag Assistant: before clicking, consent shows "denied"; after Accept, "granted".

== Per-site options (code snippet) ==
add_filter( 'tsc_config', function ( $c ) {
    $c['marketing']      = true;               // ask for advertising cookies as well
    $c['analytics_default'] = true;            // analytics on until the visitor clicks Reject
    $c['policy_url']     = home_url( '/privacy/' );
    $c['accept_classes'] = 'btn--accent';      // match the site's ACSS button role
    $c['reject_classes'] = 'btn--accent btn--outline';
    return $c;
} );

== Mailchimp for WooCommerce ==
If that plugin is active, its cookies and tracking wait for Accept (on by default):
- PHP cookies (landing site, campaign ID, shopper email) via its mailchimp_allowed_to_use_cookie filter.
- Browser cookies: mailchimp_public_data.allowed_to_set_cookies is reset from the visitor's own choice (safe with page caching).
- Mailchimp's site script (the pixel) is printed as type="text/plain" and only runs after Accept.
- Reject removes any mailchimp_* cookies.
Turn this off for a site with  $c['mailchimp'] = false;  in the tsc_config filter.

== WooCommerce order attribution ==
WooCommerce's sbjs_* cookies (how a visitor found the site) wait for Accept (on by default).
Reject switches it off and removes the cookies. Turn off with  $c['order_attribution'] = false;

== Updates ==
Sites check update.json in tracksidedigital/trackside-consent (main branch).
To release: bump Version + TSC_VERSION, add a changelog line, publish a GitHub release
with tag X.Y.Z and trackside-consent.zip attached, then update version + download_url
in update.json. Sites see it under Plugins (or click "Check for updates" on the plugin row).

== Changelog ==
1.3.2  Update checks read update.json (no GitHub API limits or tokens).
1.3.1  New option analytics_default: analytics run until Reject; marketing still waits for Accept.
1.3.0  Updates from GitHub releases (Plugins screen shows new versions).
1.2.0  Hold WooCommerce order attribution (sbjs_* cookies) until consent.
1.1.0  Hold Mailchimp for WooCommerce cookies and its site script until consent.
1.0.2  Previous release.

== dataLayer events ==
tsc_consent_ready   fired on each page for returning visitors (tsc_analytics, tsc_marketing)
tsc_consent_update  fired when someone clicks Accept or Reject
