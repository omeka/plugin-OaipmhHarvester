<?php

class OaipmhHarvester_Form_Harvest extends Omeka_Form
{
    public function init()
    {
        parent::init();
        $this->addElement('text', 'base_url', [
            'label' => 'Base URL',
            'description' => 'The base URL of the OAI-PMH data provider.',
            'size' => 60,
        ]);

        $this->applyOmekaStyles();
        $this->setAutoApplyOmekaStyles(false);

        $this->addElement('submit', 'submit_view_sets', [
            'label' => 'View Sets',
            'class' => 'submit submit-medium',
            'decorators' => ([
                'ViewHelper',
                ['HtmlTag', ['tag' => 'div', 'class' => 'field']]])
        ]);
    }
}
