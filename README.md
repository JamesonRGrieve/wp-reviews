# wp-reviews

Shows the reviews your business has on Google on your WordPress site: all of them, unchanged, with Google's own rating.
Free, without a paid tier, and without a third party between your site and Google.

## What it does

- Fetches every review of one verified business location once a day, through Google's Business Profile API.
- Shows them, newest first, with the block **Google reviews** or the shortcode `[wp_reviews count="6" photos="1"]`.
- Shows Google's own average and count, linked to your page on Google Maps.
- Shows your published replies.

## What it doesn't do, on purpose

- **Hide low ratings or change a text.** Google's rules forbid manipulating reviews, so there is no such setting.
- **Calculate a rating.** Only Google's own summary is shown.
- **Add star ratings to your search results.** Google ignores ratings a business publishes about itself.
- **Load anything from Google in your visitors' browsers.** Reviewers' photos come from Google's servers, so they are off
  until you turn them on.

## What you need

1. A verified Google Business Profile, and an account that manages it.
2. A Google Cloud project of your own that
   [Google has approved for the Business Profile APIs](https://developers.google.com/my-business/content/prereqs). Until it
   is approved, its request limit is 0 and nothing can be fetched.
3. An OAuth client ID of the type "web application" in that project. The settings page shows the redirect address to enter.

Then fill in **Settings → Google reviews** and choose **Connect with Google**.

## What it stores

- **The reviews**, for at most 29 days. Google allows 30. A daily job replaces them, or deletes them when it can't.
- **The client secret and Google's refresh token**, encrypted with your site's own salts. If the salts change, enter the
  secret and connect again.

**Disconnect** withdraws the plugin's access at Google and deletes the reviews. Uninstalling deletes everything it stored
on your site; disconnect first if you also want the access withdrawn.

## Status

Not released yet, and never run against Google. It follows Google's published description of the API, and is tested on a
real WordPress with a stand-in for Google that gives made-up answers.

Requires WordPress 7.0 and PHP 8.3.

## License

AGPL-3.0-or-later. Not affiliated with or endorsed by Google.
