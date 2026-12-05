<?php

declare(strict_types=1);

use Studeo\Blog\Support\InputData;
use Studeo\Blog\Support\OutputData;
use Studeo\Blog\Support\PublicAction;
use Studeo\Check\Engine\RuleSet;
use Studeo\Check\Profiles\Cap1Rules;
use Studeo\Check\Profiles\LaravelRules;
use Studeo\Check\Rules\Laravel\ActionShape;
use Studeo\Check\Rules\Laravel\SystemActionUsage;

if (! class_exists(BlogCheckRules::class, false)) {
    final class BlogCheckRules
    {
        public function rules(): RuleSet
        {
            return Cap1Rules::make()->rules()->merge(
                RuleSet::of(
                    ActionShape::options(),
                    SystemActionUsage::options(
                        systemAttribute: PublicAction::class,
                    ),
                ),
                LaravelRules::make(
                    inputBase: InputData::class,
                    outputBase: OutputData::class,
                )->rules(),
            );
        }
    }
}

return BlogCheckRules::class;
