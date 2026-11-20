<?php
namespace Hierarchy\Controller;

use Hierarchy\Module;
use Hierarchy\Service\HierarchyBuilder\HierarchyBuilder;
use Hierarchy\Service\HierarchyUpdater\HierarchyUpdater;
use Laminas\Mvc\Controller\AbstractActionController;
use Laminas\View\Model\ViewModel;
use Laminas\Form\Form;
use Omeka\Stdlib\Message;

class IndexController extends AbstractActionController
{
    protected $form;

    protected $hierarchyUpdater;

    protected $hierarchyBuilder;

    public function __construct(HierarchyUpdater $hierarchyUpdater, HierarchyBuilder $hierarchyBuilder)
    {
        $this->hierarchyUpdater = $hierarchyUpdater;
        $this->hierarchyBuilder = $hierarchyBuilder;
    }

    public function buildAction()
    {
        if (!$this->getRequest()->isPost()) {
            return $this->redirect()->toRoute('admin/hierarchy');
        }
        $form = $this->getForm(Form::class);
        $form->setData($this->params()->fromPost());
        if (!$form->isValid()) {
            $this->messenger()->addFormErrors($form);
            return $this->redirect()->toRoute('admin/hierarchy');
        }

        $label = sprintf(
            $this->translate('Relational metadata (%s)'), // @translate
            date('Y-m-d H:i')
        );
        $result = $this->hierarchyBuilder->build(Module::RELATIONAL_PROPERTIES, $label);
        if (!$result) {
            $this->messenger()->addWarning(new Message(
                'No hierarchy was built: no item sets are linked to other item sets by %s.', // @translate
                implode(', ', array_keys(Module::RELATIONAL_PROPERTIES))
            ));
        } else {
            $this->messenger()->addSuccess(new Message(
                'Built hierarchy "%1$s" with %2$s groupings.', // @translate
                $result['hierarchy']->getLabel(),
                $result['groupings']
            ));
        }
        return $this->redirect()->toRoute('admin/hierarchy');
    }

    public function indexAction()
    {
        $this->form = $this->getForm(Form::class)->setAttribute('id', 'hierarchy-form');

        if ($this->getRequest()->isPost()) {
            $formData = $this->params()->fromPost();
            if (isset($formData['layout']) && $formData['layout'] == 'hierarchy') {
                $content = $this->viewHelpers()->get('hierarchyHelper')->hierarchyFormElement($this->form);
                $this->response = $this->getResponse();
                $this->response->setContent($content);
                return $this->response;
            } else {
                $this->form->setData($formData);
                if ($this->form->isValid()) {
                    unset($formData['form_csrf']);
                    foreach ($formData['hierarchy'] as $hierarchyData) {
                        $this->hierarchyUpdater->updateHierarchy($hierarchyData);
                    }
                    if ($this->response) {
                        $this->messenger()->addSuccess('Hierarchy successfully updated'); // @translate
                        return $this->redirect()->refresh();
                    }
                } else {
                    $this->messenger()->addFormErrors($this->form);
                }
            }
        }

        $view = new ViewModel;
        $view->setVariable('form', $this->form);
        $view->setVariable('buildForm', $this->getForm(Form::class)->setAttribute('id', 'hierarchy-build-form'));
        return $view;
    }

    public function groupingFormAction()
    {
        $view = new ViewModel;
        $view->setTerminal(true);

        $itemSetArray = [];
        $itemSets = $this->api()->search('item_sets')->getContent();
        foreach ($itemSets as $itemSet) {
            if ($itemSet->title() != '') {
                $itemSetArray[$itemSet->id()] = $itemSet->title();
            }
        }

        $view->setVariable('itemSetArray', $itemSetArray);
        $view->setVariable('data', $this->params()->fromPost());
        return $view;
    }
}
