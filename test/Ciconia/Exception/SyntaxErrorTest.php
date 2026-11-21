<?php


class SyntaxErrorTest extends \PHPUnit\Framework\TestCase
{

    public function testSyntaxErrorPointsRightLineNumber()
    {
        $this->expectException(\Ciconia\Exception\SyntaxError::class);
        $this->expectExceptionMessage('[link] Unable to find id "id" in Reference-style link at line 3');
        $md = new \Ciconia\Ciconia();
        $md->render(<<< EOL
This is a paragraph

This is a [paragraph][id].

<pre>
preformatted text
</pre>
EOL
, array('strict' => true)
);
    }

}