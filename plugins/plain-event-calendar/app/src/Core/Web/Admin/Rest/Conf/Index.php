<?php

namespace Resplease\Core\Web\Admin\Rest\Conf;

use Plainwork\Core\App;
use Plainwork\Http\Request;
use Plainwork\Http\Redirect;
use Plainwork\DateTime\DateTimeFormatter;
use Plainwork\Ui\Html;
use Resplease\Core\Setting;
use Resplease\Core\Model\Rest\TokenManager;

final class Index
{
    public $app = App::class;
    public $setting = Setting::class;
    public $dtf = DateTimeFormatter::class;
    public $tokenManager = TokenManager::class;

    public function __invoke(Request $request)
    {
        $html = new Html();

        $form = $html->form();
        $ret = $html->blockList();

    /* enabled? */
        $settingValue = $this->setting->get('api_on') ?? true;
        $on = (null === $settingValue) ? true : ($settingValue ? true : false);
        $form->add($html->checkboxInput('on')->setValue($on)->setLabel('__Enable REST API__'));
        $ret->add($html->dl(null, $form->input('on')));

    /* auth token */
        $v = $this->tokenManager->get();
        $form->add($html->textInput('token')->setValue($v));
        $ret->add(
            $html->dl(
                '__Authentication token__',
                $html->blockList(
                    $form->input('token'),
                    '__This token is required for creating, updating and deleting.__'
                )->smallSpacing()
            )
        );

    /* token name */
        $v = 'X-WP-PlainEventCalendar-Token';
        $v = $html->card($v);
        $ret->add(
            $html->dl(
                '__HTTP header name for the authentication token__',
                $html->blockList(
                    $v,
                    '__Supply the above token code with this HTTP header.__'
                )->smallSpacing()
            )
        );

        $values = $form->grab($request);
        if ($values && $form->isValid()) {
            $v = $values['on'] ? 1 : 0;
            $this->setting->set('api_on', $v);
            if (isset($values['token'])) {
                $this->tokenManager->set($values['token']);
            }

            return (new Redirect('..'));
            // return (new Redirect('.'))->withMessage('__Settings updated__');
        }

        $btns = $html->menu()
            ->add($html->button('__Save__'))
            ;

        $ret = $html->blockList($ret, $html->dl(null, $btns))->largeSpacing();

        $form->setContent($ret);
        $ret = $form;

        $ret = $html->main($ret);
        $ret->title = $html->el('h1', '__REST configuration__');

        return $ret;
    }
}
