<?php

namespace Resplease\Web\Admin\Page;

use Plainwork\Core\App;
use Plainwork\Http\Request;
use Plainwork\Ui\Html;
use Plainwork\Ui\Component\Main;
use Plainwork\Ui\Component\Link;
use Plainwork\Ui\Component\Dl;
use Plainwork\HelperWordpress\ShortcodeHelper;

class PublishSettingPage
{
    public $app = App::class;

    public function __invoke(Request $request)
    {
        $html = new Html();

        $ret = $this->render($request);
        $ret = $html->blockList($html->el('h1', '__Publish on frontend__'), $ret);

        $ret = $html->main($ret);

        return $ret;
    }

    public function render(Request $request)
    {
        $shortcode = 'plain-event-calendar';
        $posts = ShortcodeHelper::getPostsByShortcode($shortcode);

        ob_start();
        ?>

<p>
__Copy and paste the following shortcode into any page or post content to display the list of upcoming events.__
</p>

<div style="margin-top: 1em;">
<form>
<label>
    <span>__Shortcode__</span>
    <span>
        <?php $v = esc_attr($shortcode); ?>
        <input type="text" onclick="this.focus(); this.select();" value="[<?php echo $v; ?>]" readonly>
    </span>
</label>
</form>
</div>

<div style="margin-top: 1em;">
    <h2>__Current pages and posts with the shortcode__</h2>

    <div style="margin-top: 1em;">
    <table>
    <tbody>
        <?php if ($posts) : ?>
            <?php foreach ($posts as $p) : ?>
            <tr>
                <td>
                    <a href="<?php echo esc_url($p['link']); ?>" target="_blank">
                        <span><?php echo esc_html($p['title']); ?></span>
                    </a>
                </td>
            </tr>
            <?php endforeach; ?>
        <?php else : ?>
            <tr>
                <td>__No results__</td>
            </tr>
        <?php endif; ?>
    </tbody>
    </table>
    </div>

        <?php if (current_user_can('edit_posts')) : ?>
            <?php
            $to = admin_url('post-new.php');
            ?>
        <div style="margin-top: 1em;">
            <a class="page-title-action" href="<?php echo $to; ?>" target="_blank">
                <i>+</i> <span>__Add new post__</span>
            </a>
        </div>
        <?php endif; ?>
</div>

        <?php
        $ret = ob_get_clean();

        return $ret;
    }
}
