# Aeromu FAQ

## Q: Why is Aeromu detected as a virus? Is it actually malicious? I don't trust it.

In short: No, but follow your best judgement when installing unfamiliar programs.

**A:** Aeromu is a free-and-open-source program that has no money at all going into its development. One of the limitations here is that we cannot digitally sign our program, because digital signatures cost hundreds of dollars per year to maintain. Many antiviruses are a lot more skeptical about the behaviour of programs lacking digital signatures because they are easier to produce and so the lowest-hanging fruit of malware will also be unsigned.

Aeromu uses NSIS now so this does not apply: ~~As for past examples of antivirus detections we've tripped, we got the "Dropper" detection from a whopping 7 out of the 72 (SEVENTY-TWO) engines that VirusTotal provides ON OUR SETUP WIZARD. In fact, if you scanned the installed files, they wouldn't be detected at all. "Dropper" just means a program that "drops" (or puts) files onto your disk. We also know these as setup wizards or self-extracting installers. This is a completely harmless detection that might as well say "potentially-unwanted program".~~

The source code of Aeromu is public and free for all to scrutinise. Sensitive information, such as your Discord token, is stored in a secure manner on your system and only shared with Discord API requests which require it. Although Aeromu makes some requests to other web resources, i.e. GitHub User Content for checking for updates and retrieving the news, we do not share any of your Discord account information with these foreign servers. (Feel free to analyse network traffic of Aeromu in Wireshark or Fiddler too)

However, we still suggest that you follow your best judgement. If you do not trust a program, then you should not use it.

## Q: Does Aeromu support macOS, Linux, Android, or iOS?

In short: Windows 7+ only.

**A:** Aeromu only supports Windows 7 and later releases of Windows. You may able to get it working on macOS or Linux with Wine, but you're on your own there.

## Q: Will you make an official port for macOS, Linux, Android, or iOS?

Aeromu may be ported to Avalonia for macOS/Linux.

A mobile version of Aeromu for Android and/or iOS would practically require a complete rewrite and redesign as mobile user interfaces use fundamentally different design traits from traditional desktop applications, such as the one we're imitating, Windows Live Messenger. Therefore, a mobile port is not considered.

## Q: Does Aeromu support Windows 10 or 11?

**A:** Yes!

Microsoft themselves care a lot about backwards compatibility—Windows is famous for it—and even the original Windows Live Messenger client has no troubles running on the latest versions of Windows. Aeromu is completely written from the ground up and tested exclusively on modern versions of Windows, so it would be pretty strange if it somehow didn't support Windows 10 or 11.

## Q: When will X feature be added?

**A:** We do not have a particular schedule or priority order for the implementation of most features. Features are added by contributors in their free time when they want to work on them. If you want to add a feature yourself, feel free to clone the source code and play around with it.

## Q: How are scenes and ads submitted?

**A:** Open a pull request with the ad or scene you wish to submit.

## Q: My account got marked as spam from using Aeromu!

**A:** This is a somewhat benign affliction. Just reset your password and be more careful with how you use Aeromu. Aeromu is a custom client which is imperfect about abiding certain Discord restrictions (i.e. character length or rate limits), and can sometimes trip an automated spam check. Discord will usually associate this with a hijacked account.