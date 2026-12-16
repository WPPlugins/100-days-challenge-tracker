=== 100 Days Challenge Tracker ===
Contributors: owadud655
Tags: habit-tracker, goal-tracker, challenge, streak, progress
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Track daily goals and habits in a 100-day challenge, build streaks, and share your progress with a public page and share buttons.

== Description ==

**100 Days Challenge Tracker** turns any goal into a simple 100-day challenge. Add the things you want to do every day, tap **Done** or **Missed** in a few seconds, and watch your streak, your 100-day grid and your journey grow.

It is built so that a child can use it without reading instructions, and it works well on phones.

= Why you will like it =

* **One-tap daily check-in.** Each goal is a large card with Done and Missed buttons. Not answering is never counted as failing.
* **Streaks and progress.** See your current streak, best streak, completion rate and a colour-and-symbol grid of all 100 days.
* **Automatic board.** Goals move on their own through Goals, Started, Halfway, Almost There and Finished.
* **Details that matter.** Ask a quick follow-up when a goal is done: choose between your own options (for example Home workout or Gym) or type a note (for example the book you read).
* **Optional consequences.** Add extra work or a penalty when a goal is missed, or leave it off. They can also be shown on your public page.
* **Celebrations and achievements.** Small milestone celebrations on days 1, 7, 25, 50, 75, 90 and the last day.
* **Fix earlier days.** Forgot to record a day? Go back and fill it in, and add goals to earlier days if you started them later.
* **Undo everywhere.** Mistakes are easy to reverse.
* **Light and dark mode, compact or comfortable spacing.**
* **Optional daily reminder** by e-mail.
* **Accessible.** Keyboard friendly, labelled controls, visible focus, and status is never shown by colour alone.

= Show your progress on your website (optional) =

Turn on **Show on my website** in the plugin settings, then either:

* choose a page and the progress is added to it automatically, or
* paste the shortcode `[hundred_days_challenge]` into any page or post.

Visitors see your challenge name, the day, your streak and the parts you choose to show: today's score, stats, goals, penalties, the 100-day grid and the journey. Hovering or tapping a day opens a small popup with that day's update. You can hide missed days, hide goal details, or limit the page to logged-in users.

Under the grid there are optional share buttons for Facebook, LinkedIn, X, WhatsApp, Telegram, e-mail and copy link, plus the share sheet on phones.

= Private by default =

Nothing is public until you switch it on. Each user has their own private challenge.

== Installation ==

1. Upload the `100-days-challenge-tracker` folder to `/wp-content/plugins/`, or install the plugin from **Plugins > Add New**.
2. Activate the plugin.
3. Open **100 Days Challenge** in the admin menu. A short welcome wizard asks for a name, a start date and your first goal.
4. Optional: open **Settings** and use **Show on my website** to publish your progress.

== Frequently Asked Questions ==

= Can I use a different number of days? =

Yes. The default is 100 days, and you can choose any length from 7 to 365 days in **Settings**.

= How do I show my progress to visitors? =

In **Settings > Show on my website**, switch it on and either pick a page or copy the shortcode `[hundred_days_challenge]`. You can limit what is shown with `[hundred_days_challenge sections="goals,grid"]` (available parts: today, stats, goals, penalties, grid, journey), and hide the share buttons on one page with `share="no"`.

= Can visitors see my penalties? =

Only if you leave **Penalties and consequences** ticked under **Settings > Show on my website**. They need the Goals part and are hidden when **Hide missed days** is on.

= Who can see the public page? =

Nobody, until you turn it on. After that you choose between everyone and logged-in users only.

= I forgot to record some days. What now? =

Open **Today**. A note shows how many earlier days have no answer, with a **Fix it** button. If you added a goal later, the same screen offers to count it from an earlier day.

= Does it work with caching plugins? =

Yes. The public widget is cleared from common page caches whenever you record a day or change settings. If a caching or optimisation plugin delays or combines JavaScript, exclude this plugin's script. The network share buttons are ordinary links and work even without JavaScript.

= What data does the plugin store? =

Each user's challenge name and dates, goals, daily check-ins (including optional details such as a book name) and a few preferences. Everything is stored in your own site database. The plugin supports the WordPress personal data export and erase tools.

= How do I delete all data? =

Deleting the plugin keeps your data by default. To remove it, tick **Delete all plugin data when the plugin is deleted** under **Settings > Advanced** before you delete the plugin.

= Can several people use it on one site? =

Yes. Every user has a separate challenge and separate settings.

= Do the share buttons track my visitors? =

No. They are plain links. A social network only receives information when a visitor clicks one.

== Changelog ==

= 1.0.2 =
* Tested with WordPress 7.2.

= 1.0.1 =
* The public page can now show penalties and consequences (optional).

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.0.2 =
Tested with WordPress 7.2. No other changes.

= 1.0.1 =
Penalties can now be shown on the public page. Sites that already show goals get this part switched on; you can turn it off in the settings.

= 1.0.0 =
Initial release.

== External services ==

This plugin does not send data to any external service by itself. If you enable the optional share buttons, each button is a link. Only when a visitor clicks it, their browser opens that network's own sharing page, with the page address and the share text you see on the button (for example "Day 19 of 100"). Nothing is sent before the click.

* Facebook: terms https://www.facebook.com/terms.php and privacy https://www.facebook.com/privacy/policy/
* LinkedIn: terms https://www.linkedin.com/legal/user-agreement and privacy https://www.linkedin.com/legal/privacy-policy
* X: terms https://x.com/en/tos and privacy https://x.com/en/privacy
* WhatsApp: terms https://www.whatsapp.com/legal/terms-of-service and privacy https://www.whatsapp.com/legal/privacy-policy
* Telegram: terms https://telegram.org/tos and privacy https://telegram.org/privacy
