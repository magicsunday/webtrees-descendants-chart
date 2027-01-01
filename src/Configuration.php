<?php

/**
 * This file is part of the package magicsunday/webtrees-descendants-chart.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Webtrees\DescendantsChart;

use Fisharebest\Webtrees\Enums\HttpRequestMethod;
use Fisharebest\Webtrees\Enums\TextDirection;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Module\AbstractModule;
use Fisharebest\Webtrees\Module\PedigreeChartModule;
use Fisharebest\Webtrees\Validator;
use MagicSunday\Webtrees\DescendantsChart\Enum\DescendantLine;
use MagicSunday\Webtrees\DescendantsChart\Support\ContextText;
use MagicSunday\Webtrees\ModuleBase\Model\NameAbbreviation;
use Psr\Http\Message\ServerRequestInterface;

use function array_column;

/**
 * Configuration class.
 *
 * @author  Rico Sonntag <mail@ricosonntag.de>
 * @license https://opensource.org/licenses/GPL-3.0 GNU General Public License v3.0
 * @link    https://github.com/magicsunday/webtrees-descendants-chart/
 */
final class Configuration
{
    /**
     * Tree layout variants.
     *
     * @see PedigreeChartModule
     */
    public const string LAYOUT_TOPBOTTOM = PedigreeChartModule::STYLE_DOWN;

    public const string LAYOUT_BOTTOMTOP = PedigreeChartModule::STYLE_UP;

    public const string LAYOUT_LEFTRIGHT = PedigreeChartModule::STYLE_RIGHT;

    public const string LAYOUT_RIGHTLEFT = PedigreeChartModule::STYLE_LEFT;

    /**
     * The default number of generations to display.
     */
    public const int DEFAULT_GENERATIONS = 4;

    /**
     * Minimum number of displayable generations.
     */
    public const int MIN_GENERATIONS = 2;

    /**
     * Maximum number of displayable generations.
     */
    public const int MAX_GENERATIONS = 25;

    /**
     * Tree layout.
     */
    public const string DEFAULT_TREE_LAYOUT = self::LAYOUT_LEFTRIGHT;

    /**
     * Married-names display mode: only the birth name is shown.
     */
    public const string MARRIED_NAMES_OFF = 'off';

    /**
     * Married-names display mode: the married name replaces the birth name.
     */
    public const string MARRIED_NAMES_ONLY = 'married_only';

    /**
     * Married-names display mode: birth name with married surname appended in
     * brackets, e.g. "Schmidt (Müller)".
     */
    public const string MARRIED_NAMES_BIRTH_AND_MARRIED = 'birth_and_married';

    /**
     * @var list<string>
     */
    private const array MARRIED_NAMES_MODES = [
        self::MARRIED_NAMES_OFF,
        self::MARRIED_NAMES_ONLY,
        self::MARRIED_NAMES_BIRTH_AND_MARRIED,
    ];

    // The memoised getters below are each called once per node while the tree is
    // built. AbstractModule::getPreference() runs a `module_setting` query on
    // every call and holds no cache, and Validator::__construct() re-scans all
    // request parameters for valid UTF-8, so both costs would scale with the
    // size of the chart. Each getter therefore returns its memoised value
    // before doing either — an assignment at the return site would be too
    // late, because the validator is built above it.

    /**
     * The resolved number of generations to display, or null until first resolved.
     */
    private ?int $generations = null;

    /**
     * The resolved tree layout, or null until first resolved.
     */
    private ?string $layout = null;

    /**
     * Whether spouses are hidden, or null until first resolved.
     */
    private ?bool $hideSpouses = null;

    /**
     * The resolved descendant line, or null until first resolved.
     */
    private ?DescendantLine $descendantLine = null;

    /**
     * The resolved married-names display mode, or null until first resolved.
     */
    private ?string $marriedNamesMode = null;

    /**
     * Whether nicknames are shown, or null until first resolved.
     */
    private ?bool $showNicknames = null;

    /**
     * Whether a click opens a new tab, or null until first resolved.
     */
    private ?bool $openNewTabOnClick = null;

    /**
     * Whether the alternative name is shown, or null until first resolved.
     */
    private ?bool $showAlternativeName = null;

    /**
     * Whether the detail panel is shown, or null until first resolved.
     */
    private ?bool $showDetailPanel = null;

    /**
     * Configuration constructor.
     *
     * @param ServerRequestInterface $request
     * @param AbstractModule         $module
     */
    public function __construct(
        /**
         * The current request instance.
         */
        private readonly ServerRequestInterface $request,
        private readonly AbstractModule $module,
    ) {
    }

    /**
     * Returns the validator for whichever side of the request carries the
     * parameters.
     *
     * Not memoised: every caller is a getter that returns its own memoised value
     * before reaching this, so it runs at most once per setting per request.
     */
    private function requestValidator(): Validator
    {
        if ($this->request->getMethod() === HttpRequestMethod::POST->value) {
            return Validator::parsedBody($this->request);
        }

        return Validator::queryParams($this->request);
    }

    /**
     * Returns the number of generations to display.
     *
     * @return int
     */
    public function getGenerations(): int
    {
        if ($this->generations !== null) {
            return $this->generations;
        }

        $validator = $this->requestValidator();

        return $this->generations = $validator
            ->isBetween(self::MIN_GENERATIONS, self::MAX_GENERATIONS)
            ->integer(
                'generations',
                (int) $this->module->getPreference(
                    'default_generations',
                    (string) self::DEFAULT_GENERATIONS
                )
            );
    }

    /**
     * Returns a list of possible selectable generations.
     *
     * @return string[]
     */
    public function getGenerationsList(): array
    {
        $result = [];

        foreach (range(self::MIN_GENERATIONS, self::MAX_GENERATIONS) as $value) {
            $result[$value] = I18N::number($value);
        }

        return $result;
    }

    /**
     * Returns the tree layout.
     *
     * @return string
     */
    public function getLayout(): string
    {
        if ($this->layout !== null) {
            return $this->layout;
        }

        $validator = $this->requestValidator();

        return $this->layout = $validator
            ->isInArray([
                self::LAYOUT_BOTTOMTOP,
                self::LAYOUT_LEFTRIGHT,
                self::LAYOUT_RIGHTLEFT,
                self::LAYOUT_TOPBOTTOM,
            ])
            ->string(
                'layout',
                $this->module->getPreference(
                    'default_layout',
                    self::DEFAULT_TREE_LAYOUT
                )
            );
    }

    /**
     * Returns the available tree layouts.
     *
     * @return string[]
     */
    public function getLayouts(): array
    {
        $left   = view('icons/pedigree-left') . ContextText::resolve(I18N::translateContext('webtrees-descendants-chart', 'left'), 'left');
        $right  = view('icons/pedigree-right') . ContextText::resolve(I18N::translateContext('webtrees-descendants-chart', 'right'), 'right');
        $top    = view('icons/pedigree-up') . ContextText::resolve(I18N::translateContext('webtrees-descendants-chart', 'up'), 'up');
        $bottom = view('icons/pedigree-down') . ContextText::resolve(I18N::translateContext('webtrees-descendants-chart', 'down'), 'down');

        if (I18N::textDirection() === TextDirection::RTL) {
            return [
                self::LAYOUT_LEFTRIGHT => $left,
                self::LAYOUT_RIGHTLEFT => $right,
                self::LAYOUT_BOTTOMTOP => $top,
                self::LAYOUT_TOPBOTTOM => $bottom,
            ];
        }

        return [
            self::LAYOUT_RIGHTLEFT => $left,
            self::LAYOUT_LEFTRIGHT => $right,
            self::LAYOUT_BOTTOMTOP => $top,
            self::LAYOUT_TOPBOTTOM => $bottom,
        ];
    }

    /**
     * Returns whether to hide spouses or not.
     *
     * @return bool
     */
    public function getHideSpouses(): bool
    {
        if ($this->hideSpouses !== null) {
            return $this->hideSpouses;
        }

        $validator = $this->requestValidator();

        return $this->hideSpouses = $validator
            ->boolean(
                'hideSpouses',
                (bool) $this->module->getPreference(
                    'default_hideSpouses',
                    '0'
                )
            );
    }

    /**
     * Returns the line of descent the chart follows below its subject.
     *
     * Reads the `descendantLine` request parameter when it is one of the known
     * words, otherwise the `default_descendantLine` module preference. Returns
     * {@see DescendantLine::All} when neither is a known word.
     */
    public function getDescendantLine(): DescendantLine
    {
        if ($this->descendantLine instanceof DescendantLine) {
            return $this->descendantLine;
        }

        $validator = $this->requestValidator();

        $line = $validator
            ->isInArray(array_column(DescendantLine::cases(), 'value'))
            ->string(
                'descendantLine',
                $this->module->getPreference(
                    'default_descendantLine',
                    DescendantLine::All->value
                )
            );

        return $this->descendantLine = DescendantLine::tryFrom($line) ?? DescendantLine::All;
    }

    /**
     * Returns the descendant lines keyed by storage value, with translated
     * labels, for use in the chart form and the configuration form.
     *
     * @return array<string, string>
     */
    public function getDescendantLines(): array
    {
        return [
            DescendantLine::All->value      => I18N::translate('All descendants'),
            DescendantLine::Paternal->value => I18N::translate('Paternal line (father to son)'),
            DescendantLine::Maternal->value => I18N::translate('Maternal line (mother to child)'),
        ];
    }

    /**
     * Returns the married-names display mode (one of the MARRIED_NAMES_*
     * constants).
     *
     * Reads the `marriedNamesMode` request parameter when present; otherwise
     * falls back to the `default_marriedNamesMode` module preference; otherwise
     * migrates from the legacy `default_showMarriedNames` boolean preference
     * (true → `married_only`, false → `off`). Returns `off` when the value is
     * unrecognised.
     *
     * @return string
     */
    public function getMarriedNamesMode(): string
    {
        // This getter resolves TWO preferences, the legacy one included.
        if ($this->marriedNamesMode !== null) {
            return $this->marriedNamesMode;
        }

        $validator = $this->requestValidator();

        $legacyDefault = ((bool) $this->module->getPreference('default_showMarriedNames', '0'))
            ? self::MARRIED_NAMES_ONLY
            : self::MARRIED_NAMES_OFF;

        $default = $this->module->getPreference('default_marriedNamesMode', $legacyDefault);

        $mode = $validator->string('marriedNamesMode', $default);

        $this->marriedNamesMode = in_array($mode, self::MARRIED_NAMES_MODES, true)
            ? $mode
            : self::MARRIED_NAMES_OFF;

        return $this->marriedNamesMode;
    }

    /**
     * Returns the list of married-names display modes keyed by storage value,
     * with translated labels — for use in the configuration form.
     *
     * @return array<string, string>
     */
    public function getMarriedNamesModes(): array
    {
        return [
            self::MARRIED_NAMES_OFF               => I18N::translate('Birth name only'),
            self::MARRIED_NAMES_ONLY              => I18N::translate('Married name only'),
            self::MARRIED_NAMES_BIRTH_AND_MARRIED => I18N::translate('Birth name with married name in brackets'),
        ];
    }

    /**
     * Returns whether to open a new browser window/tab on left-click on an
     * individual or not.
     *
     * @return bool
     */
    public function getOpenNewTabOnClick(): bool
    {
        if ($this->openNewTabOnClick !== null) {
            return $this->openNewTabOnClick;
        }

        $validator = $this->requestValidator();

        return $this->openNewTabOnClick = $validator
            ->boolean(
                'openNewTabOnClick',
                (bool) $this->module->getPreference(
                    'default_openNewTabOnClick',
                    '1'
                )
            );
    }

    /**
     * Returns true when the legacy GEDCOM `2 NICK` value should be displayed in
     * quotes between the given names and the surname (e.g. `Martin "Chalky"
     * White`). Default off so existing trees keep the post-2.0 webtrees
     * rendering.
     *
     * @return bool
     */
    public function getShowNicknames(): bool
    {
        if ($this->showNicknames !== null) {
            return $this->showNicknames;
        }

        $validator = $this->requestValidator();

        return $this->showNicknames = $validator
            ->boolean(
                'showNicknames',
                (bool) $this->module->getPreference(
                    'default_showNicknames',
                    '0'
                )
            );
    }

    /**
     * Returns whether the detail panel with the facts of the selected person is
     * shown. It is off unless the request or the module preference turns it on.
     *
     * @return bool
     */
    public function getShowDetailPanel(): bool
    {
        if ($this->showDetailPanel !== null) {
            return $this->showDetailPanel;
        }

        $validator = $this->requestValidator();

        return $this->showDetailPanel = $validator
            ->boolean(
                'showDetailPanel',
                (bool) $this->module->getPreference(
                    'default_showDetailPanel',
                    '0'
                )
            );
    }

    /**
     * Returns whether to show the alternative name of an individual or not.
     *
     * @return bool
     */
    public function getShowAlternativeName(): bool
    {
        if ($this->showAlternativeName !== null) {
            return $this->showAlternativeName;
        }

        $validator = $this->requestValidator();

        return $this->showAlternativeName = $validator
            ->boolean(
                'showAlternativeName',
                (bool) $this->module->getPreference(
                    'default_showAlternativeName',
                    '0'
                )
            );
    }

    /**
     * Returns whether to hide the SVG export button or not.
     *
     * @return bool
     */
    public function getHideSvgExport(): bool
    {
        $validator = $this->requestValidator();

        return $validator
            ->boolean(
                'hideSvgExport',
                (bool) $this->module->getPreference(
                    'default_hideSvgExport',
                    '0'
                )
            );
    }

    /**
     * Returns whether to hide the PNG export button or not.
     *
     * @return bool
     */
    public function getHidePngExport(): bool
    {
        $validator = $this->requestValidator();

        return $validator
            ->boolean(
                'hidePngExport',
                (bool) $this->module->getPreference(
                    'default_hidePngExport',
                    '0'
                )
            );
    }

    /**
     * Returns the dropdown options for the name-abbreviation strategy in the
     * admin config form. Keyed by the persisted enum value.
     *
     * @return array<string, string>
     */
    public function getNameAbbreviationList(): array
    {
        return [
            NameAbbreviation::Auto->value    => I18N::translate("Automatic (based on tree's surname tradition)"),
            NameAbbreviation::Given->value   => I18N::translate('Abbreviate given names first'),
            NameAbbreviation::Surname->value => I18N::translate('Abbreviate surnames first'),
        ];
    }

    /**
     * Returns the name-abbreviation strategy as stored. A stale or invalid stored
     * value falls back to {@see NameAbbreviation::Auto} rather than being passed
     * through. The chart-render path resolves Auto to Given or Surname via the
     * tree's SURNAME_TRADITION before serialising to the JS config, see
     * {@see Module::getChartParameters()}.
     *
     * @return NameAbbreviation
     */
    public function getNameAbbreviation(): NameAbbreviation
    {
        $validator = $this->requestValidator();

        $value = $validator
            ->string(
                'nameAbbreviation',
                $this->module->getPreference(
                    'default_nameAbbreviation',
                    NameAbbreviation::Auto->value
                )
            );

        return NameAbbreviation::tryFrom($value) ?? NameAbbreviation::Auto;
    }

    /**
     * Returns the settings that have to travel with every URL the chart
     * navigates to: the re-centering link of each node, the redirect that turns
     * a form POST into a GET and the URL of the AJAX rebuild. All three read this
     * one list, so a setting cannot reach two of them and be missing from the
     * third.
     *
     * Clicking a person navigates to the page route afresh, so every setting the
     * re-centered page has to restore must travel in the URL — otherwise that
     * setting silently falls back to the module preference default. The list is
     * therefore the user-settable form fields, not just what the data facade
     * reads: `openNewTabOnClick` and `showAlternativeName` are resolved by the
     * view rather than the facade and still have to be forwarded.
     *
     * An admin preference with no form field is deliberately absent, because the
     * re-centered page resolves it from the module preference again. That holds
     * for `nameAbbreviation` and `marriedNamesMode`, which only the module
     * configuration page sets. A value that a hand-typed request parameter
     * supplies is read for that one request and is not carried over to the
     * re-centered page.
     *
     * Cheap to call per node even though it resolves several settings: each getter
     * memoises its value, and AbstractModule::getPreference() would otherwise
     * issue a database query on every call, putting the query count in linear
     * proportion to the tree size. The configuration is constructed per request,
     * so the resolved values cannot go stale within its lifetime.
     *
     * @return array{generations: int, layout: string, hideSpouses: string, descendantLine: string, showNicknames: string, openNewTabOnClick: string, showAlternativeName: string, showDetailPanel: string}
     */
    public function getRouteToggleParams(): array
    {
        return [
            'generations'         => $this->getGenerations(),
            'layout'              => $this->getLayout(),
            'hideSpouses'         => $this->getHideSpouses() ? '1' : '0',
            'descendantLine'      => $this->getDescendantLine()->value,
            'showNicknames'       => $this->getShowNicknames() ? '1' : '0',
            'openNewTabOnClick'   => $this->getOpenNewTabOnClick() ? '1' : '0',
            'showAlternativeName' => $this->getShowAlternativeName() ? '1' : '0',
            'showDetailPanel'     => $this->getShowDetailPanel() ? '1' : '0',
        ];
    }
}
