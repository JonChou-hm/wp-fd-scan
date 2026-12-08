<?php
namespace OwnerTrail\Admin;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

use OwnerTrail\Model\Event;

/**
 * What a finding means and what to do, for someone who is not a developer.
 *
 * A site owner can answer one question well: did I, or someone I hired,
 * change this, at about that time? Each finding that can be answered that
 * way asks it, with two buttons: "Yes, that was us" (marks it as expected,
 * with who said so) and "No, or not sure" (shows the steps to take). A
 * finding that looks like malware never offers "that was us": nobody
 * writes code like that by accident, and one click must not wave it away.
 */
final class Guidance
{
    /** @return array{means: string, steps: string[], ask: string, confirm: bool} raw, not escaped */
    /** True when every file a finding names is a server rules file. */
    private static function serverRules(Event $event): bool
    {
        $files = isset($event->detail['files']) && is_array($event->detail['files']) ? $event->detail['files'] : array();
        foreach ($files as $file) {
            if (!in_array(strtolower(basename((string) $file)), array('.htaccess', '.user.ini', 'web.config'), true)) {
                return false;
            }
        }

        return $files !== array();
    }

    public static function for(Event $event): array
    {
        $when = wp_date((string) get_option('date_format', 'M j, Y') . ' ' . (string) get_option('time_format', 'H:i'), $event->detectedAt);
        $malware = array(
            __('Do not acknowledge it, and do not delete it yourself yet.', 'ownertrail'),
            __('Ask your host or your developer to look at it today: copy them the file names above.', 'ownertrail'),
            __('Change every password: WordPress administrators, hosting, FTP and the database.', 'ownertrail'),
            __('Once it is cleaned, run Check code now on the Code screen to confirm.', 'ownertrail'),
        );
        if ($event->severity === Event::SEVERITY_CRITICAL) {
            return array('means' => __('This has the shape of malware. Genuine files never look like this.', 'ownertrail'), 'steps' => $malware, 'ask' => '', 'confirm' => false);
        }
        /* translators: %s: date and time */
        $askChange = sprintf(__('Did you, or someone you hired, change files on this site around %s?', 'ownertrail'), $when);
        switch ($event->ruleId) {
            case 'R6':
                if (self::serverRules($event)) {
                    return array(
                        'means' => __('A server rules file changed (.htaccess or similar). It tells the web server what may run in that folder. Security plugins and hosts write it to block code; attackers change it to let their code run or to redirect visitors.', 'ownertrail'),
                        'steps' => array(
                            __('Ask whoever looks after security (your host, a security plugin such as Wordfence, your developer) whether they changed it.', 'ownertrail'),
                            __('If nobody did: ask your developer to restore it from a backup, then change your passwords.', 'ownertrail'),
                        ),
                        'ask' => $askChange,
                        'confirm' => true,
                    );
                }
                $official = $event->severity === Event::SEVERITY_HIGH;

                return array(
                    'means' => $official
                        ? __('A file that should match the official copy from wordpress.org does not. Nobody edits these by hand, so a change here is how attackers hide code.', 'ownertrail')
                        : __('A file is different from the copy OwnerTrail saw before. It was not changed by a WordPress update or the built-in editor, but directly on the server (FTP, a file manager, your host, or another plugin). No signs of malware were found in the change.', 'ownertrail'),
                    'steps' => $official ? array(
                        __('If nobody changed it: update or reinstall that plugin (or WordPress) from the Dashboard. That puts the original back.', 'ownertrail'),
                        __('Then change your WordPress and hosting passwords.', 'ownertrail'),
                    ) : array(
                        __('If you are not sure: ask your developer whether they edited it.', 'ownertrail'),
                        __('If nobody did: restore the file from a backup, then change your passwords.', 'ownertrail'),
                    ),
                    'ask' => $askChange,
                    'confirm' => true,
                );
            case 'R7':
                return array(
                    'means' => __('A code file appeared that is not part of what is installed. Attackers add files like this; so do some backup and caching plugins.', 'ownertrail'),
                    'steps' => array(
                        __('If nobody added it: delete the files listed, using your host\'s file manager or FTP (keep a copy first if you may need evidence).', 'ownertrail'),
                        __('Then change your passwords and run Check code now.', 'ownertrail'),
                    ),
                    /* translators: %s: date and time */
                    'ask' => sprintf(__('Did you, or someone you hired, add files to this site around %s?', 'ownertrail'), $when),
                    'confirm' => true,
                );
            case 'R10':
                if ($event->severity === Event::SEVERITY_INFO || $event->severity === Event::SEVERITY_LOW) {
                    return array('means' => __('Not a problem: a note about files that are harmless but not needed.', 'ownertrail'), 'steps' => array(__('Nothing to do. Acknowledge it whenever you like.', 'ownertrail')), 'ask' => '', 'confirm' => false);
                }
                if ($event->severity === Event::SEVERITY_MEDIUM) {
                    return array('means' => __('Not malware, but these files should not be on a live site: anyone can read a backup copy of code, and leftovers can help an attacker.', 'ownertrail'), 'steps' => array(__('Safe to delete the files listed (host file manager or FTP), or ask your developer to.', 'ownertrail')), 'ask' => '', 'confirm' => false);
                }

                return array('means' => __('These files have features attackers use, such as hidden or disguised code. They can occasionally be genuine.', 'ownertrail'), 'steps' => array(__('Ask your developer to look at the files listed.', 'ownertrail'), __('If nobody recognises them: delete them, then change your passwords.', 'ownertrail')), 'ask' => $askChange, 'confirm' => true);
            case 'R14':
                return array('means' => __('Not malware: development files that came with a plugin or theme. They are not used on a live site.', 'ownertrail'), 'steps' => array(__('Nothing urgent. Your developer can remove the folders listed.', 'ownertrail')), 'ask' => '', 'confirm' => false);
            case 'R9':
                return array('means' => __('A file that runs before WordPress itself has something in it that loaders use. This is serious if you did not put it there.', 'ownertrail'), 'steps' => $malware, 'ask' => '', 'confirm' => false);
            case 'R11':
                return array('means' => __('Search engines are shown different pages from visitors. That is how SEO spam hides from site owners.', 'ownertrail'), 'steps' => array(__('Ask your host or developer to clean the site.', 'ownertrail'), __('In Google Search Console, remove the spam pages and submit your sitemap again.', 'ownertrail')), 'ask' => '', 'confirm' => false);
            case 'R12':
                return array(
                    'means' => __('A plugin or theme appeared that was not installed through WordPress, or is a tool that can change code past Code lock.', 'ownertrail'),
                    'steps' => array(__('If nobody installed it: delete it from Plugins or Appearance > Themes, then change your passwords.', 'ownertrail')),
                    /* translators: %s: date and time */
                    'ask' => sprintf(__('Did you, or someone you hired, install this around %s?', 'ownertrail'), $when),
                    'confirm' => true,
                );
            case 'R13':
                return array('means' => __('A file\'s date was set to look older than it is, a trick to make new files blend in.', 'ownertrail'), 'steps' => array(__('Ask your developer about the files listed; if nobody recognises them, delete them.', 'ownertrail')), 'ask' => $askChange, 'confirm' => true);
            case 'R8':
                return array('means' => __('Someone gained administrator access, or a way to log in without a password.', 'ownertrail'), 'steps' => array(__('If you did not do this: remove that user or application password in Users, then change your password.', 'ownertrail')), 'ask' => __('Did you, or someone you trust, make this change?', 'ownertrail'), 'confirm' => true);
            case 'R1':
            case 'R2':
            case 'R3':
                return array('means' => __('The people who control this plugin changed. Usually fine; it is also how plugins have been taken over.', 'ownertrail'), 'steps' => array(__('Read the plugin\'s latest changelog. If anything feels off, turn off its automatic updates on its OwnerTrail page.', 'ownertrail')), 'ask' => '', 'confirm' => false);
        }

        return array('means' => '', 'steps' => array(__('Read the details, then acknowledge it once you are happy.', 'ownertrail')), 'ask' => '', 'confirm' => false);
    }

    /**
     * The guidance under a finding on the Events page. Its buttons belong to
     * the page's form around the table (no nested forms).
     */
    public static function html(Event $event, bool $canWrite): string
    {
        if ($event->acknowledgedAt !== null || $event->id === null) {
            return '';
        }
        $g = self::for($event);
        $out = '<details class="ownertrail-guidance"' . ($event->severity === Event::SEVERITY_CRITICAL ? ' open' : '') . '><summary>' . esc_html__('What should I do?', 'ownertrail') . '</summary>';
        if ($g['means'] !== '') {
            $out .= '<p>' . esc_html($g['means']) . '</p>';
        }
        if ($g['ask'] !== '' && $g['confirm'] && $canWrite) {
            $out .= '<p><strong>' . esc_html($g['ask']) . '</strong></p><p>'
                . sprintf('<button type="submit" class="button button-primary button-small" name="confirm" value="%s">%s</button> ', esc_attr((string) $event->id), esc_html__('Yes, that was us', 'ownertrail'))
                . '<span class="description">' . esc_html__('No, or not sure? Follow these steps:', 'ownertrail') . '</span></p>';
        }
        $out .= '<ol><li>' . implode('</li><li>', array_map('esc_html', $g['steps'])) . '</li></ol></details>';

        return $out;
    }

    /** "3 changed files, 1 malware" for the admin notice. Raw, not escaped. */
    public static function headline(array $events): string
    {
        $kinds = array();
        foreach ($events as $event) {
            if (!$event instanceof Event) {
                continue;
            }
            if ($event->severity === Event::SEVERITY_CRITICAL) {
                $key = 'malware';
            } elseif ($event->ruleId === 'R6') {
                $key = 'changed';
            } elseif ($event->ruleId === 'R7') {
                $key = 'added';
            } elseif ($event->ruleId === 'R8') {
                $key = 'access';
            } elseif ($event->ruleId === 'R12') {
                $key = 'package';
            } else {
                $key = 'other';
            }
            $kinds[$key] = (isset($kinds[$key]) ? $kinds[$key] : 0) + 1;
        }
        $words = array(
            /* translators: %d: number */
            'malware' => _n('%d looks like malware', '%d look like malware', isset($kinds['malware']) ? $kinds['malware'] : 0, 'ownertrail'),
            /* translators: %d: number */
            'changed' => _n('%d changed file', '%d changed files', isset($kinds['changed']) ? $kinds['changed'] : 0, 'ownertrail'),
            /* translators: %d: number */
            'added' => _n('%d unexpected file', '%d unexpected files', isset($kinds['added']) ? $kinds['added'] : 0, 'ownertrail'),
            /* translators: %d: number */
            'access' => _n('%d access change', '%d access changes', isset($kinds['access']) ? $kinds['access'] : 0, 'ownertrail'),
            /* translators: %d: number */
            'package' => _n('%d unexpected plugin or theme', '%d unexpected plugins or themes', isset($kinds['package']) ? $kinds['package'] : 0, 'ownertrail'),
            /* translators: %d: number */
            'other' => _n('%d other', '%d others', isset($kinds['other']) ? $kinds['other'] : 0, 'ownertrail'),
        );
        $parts = array();
        foreach ($words as $key => $text) {
            if (!empty($kinds[$key])) {
                $parts[] = sprintf($text, $kinds[$key]);
            }
        }

        return implode(', ', $parts);
    }
}
