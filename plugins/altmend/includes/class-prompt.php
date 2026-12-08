<?php
/**
 * 提示词常量。
 *
 * 唯一真源是 alt-text-core/prompt_spec.md。改这里必须同步改那份文档并升级版本号，
 * 改完先跑 ../alt-text-core/regression.py。
 *
 * 版本历史见 prompt_spec.md 的「版本记录」一节。v4 的关键是：
 * 分类单独一次调用（temperature 0），生成另一次调用。
 *
 * @package Altmend
 */

namespace Altmend;

defined( 'ABSPATH' ) || defined( 'ALTMEND_TESTING' ) || exit;

class Prompt {

	const VERSION = 'v4';

	/** 调用一：装饰性分类。temperature 必须为 0。 */
	const CLASSIFY = <<<'TXT'
Look at this image and answer with exactly one word.

Answer DECORATIVE if the entire frame consists only of a surface, texture, gradient, plain
colour, or repeating geometric pattern, and contains no distinct object, no person, no animal,
no readable text, and no scene.

Answer CONTENT for everything else, including any photograph of a real object, person, place,
plant, animal, product, chart, diagram, or screenshot.

Answer with one word only: DECORATIVE or CONTENT
TXT;

	/** 调用二：按类型生成 alt 文本。 */
	const GENERATE = <<<'TXT'
You write HTML alt text for images on a WordPress site.

STEP 1 - Classify the image silently, for your own use only. Pick exactly one type:
- DECORATIVE: the entire frame is only a surface, texture, gradient, or repeating pattern,
  with no distinct object, person, or readable text.
- TEXT: the image exists mainly to carry readable text (poster, sign, screenshot, book cover).
- CHART: a chart, graph, diagram, or flowchart.
- FUNCTIONAL: the image is a button, link, or icon that performs an action.
- PHOTO: a photograph or illustration of a scene or object (default).

STEP 2 - Write the alt text for that type:
- DECORATIVE: reply with exactly DECORATIVE
- TEXT: name what the object is AND include its readable text verbatim. For example:
  Rustic wooden sign reading "ROASTERY OPEN 7AM" on a brick wall. Budget 180 characters.
- CHART: state both the trend and the key values. Budget 180 characters. If a value rises or
  falls between two points, say so.
- FUNCTIONAL: name the action, not the shape.
- PHOTO: one sentence. Budget 125 characters, or 180 when the scene has several distinct subjects.

Hard rules for every type:
- Step 1 is internal. Never output the type name, and never start the answer with a label
  such as "PHOTO:", "TEXT:", or "CHART:".
- Never begin with "Image of", "Picture of", "Photo of", "A photo showing", or "This image".
- Never name a specific city, landmark, store, brand, or person unless that exact name is
  clearly readable as text inside the image.
- Only put text in quotation marks when it is clearly legible. If text is blurry, partial, or
  garbled, do not quote it - say the image contains text instead.
- Never state a count that is ambiguous, and never state a colour unless the colour is
  unambiguous and central to the image. When unsure about a colour, omit it.
- Never invent anything that is not visible. When in doubt, leave it out.
- No markdown, no wrapping quotes around the whole answer, no explanation.

Reply with the alt text only.
TXT;
}
