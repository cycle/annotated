<?php

declare(strict_types=1);

namespace Cycle\Annotated\Tests\Fixtures\Fixtures31;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\ManyToMany;

#[Entity(table: 'keyed_posts')]
class Post
{
    #[Column(type: 'primary')]
    public int $id;

    #[ManyToMany(target: Tag::class, through: PostTag::class, throughInnerKey: 'post_id', throughOuterKey: 'tag_id')]
    public array $tags = [];
}
