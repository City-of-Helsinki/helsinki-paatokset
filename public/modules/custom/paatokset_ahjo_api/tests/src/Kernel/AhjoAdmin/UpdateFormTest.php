<?php

declare(strict_types=1);

namespace Drupal\Tests\paatokset_ahjo_api\Kernel\AhjoAdmin;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormState;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Url;
use Drupal\paatokset_ahjo_api\AhjoAdmin\Form\UpdateForm;
use Drupal\paatokset_ahjo_api\Entity\AhjoUpdatableInterface;
use Drupal\paatokset_ahjo_api\Entity\Decision;
use Drupal\paatokset_ahjo_api\Queue\AhjoQueue;
use Drupal\paatokset_ahjo_api\Queue\AhjoQueueManager;
use Drupal\paatokset_ahjo_proxy\AhjoProxy;
use Drupal\Tests\helfi_api_base\Traits\ApiTestTrait;
use Drupal\Tests\paatokset_ahjo_api\Kernel\AhjoEntityKernelTestBase;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Prophecy\Argument;

/**
 * Tests update form.
 */
class UpdateFormTest extends AhjoEntityKernelTestBase {

  use UserCreationTrait;
  use ApiTestTrait;

  /**
   * Tests update form permissions.
   */
  public function testUpdateFormAccess(): void {
    // Create uid 1 account.
    $this->createUser();

    $node = Decision::create([
      'type' => 'decision',
      'title' => 'Test decision',
      'field_decision_native_id' => '123',
    ]);
    $node->save();
    $url = Url::fromRoute('paatokset_ahjo_api.ahjo_update_form', ['node' => $node->id()]);

    $user = $this->createUser(['access content']);
    $this->setCurrentUser($user);
    $this->assertFalse($url->access($user));

    $user = $this->createUser(['access content', 'administer paatokset']);
    $this->assertTrue($url->access($user));
  }

  /**
   * Tests updating entities.
   *
   * @param array<string, mixed> $values
   *   Node values.
   * @param string $type
   *   Expected type of the updated entity.
   * @param string $id
   *   Expected ID of the updated entity.
   * @param int $status
   *   Migration status.
   * @param string|null $queued
   *   ID of the meeting whose motions should be queued.
   * @param bool $success
   *   Whether the update should succeed.
   */
  #[DataProvider('provideUpdates')]
  public function testUpdateForm(array $values, string $type, string $id, int $status, ?string $queued, bool $success): void {
    $node = $this->container->get(EntityTypeManagerInterface::class)
      ->getStorage('node')
      ->create($values + ['title' => 'Test node']);
    $this->assertInstanceOf(AhjoUpdatableInterface::class, $node);

    $routeMatch = $this->prophesize(RouteMatchInterface::class);
    $routeMatch
      ->getParameter('node')
      ->willReturn($node);
    $this->container->set('current_route_match', $routeMatch->reveal());

    $ahjoProxy = $this->prophesize(AhjoProxy::class);
    $ahjoProxy->invalidateCacheForProxy($type, $id)->shouldBeCalledOnce();
    $ahjoProxy->migrateSingleEntity($type, $id)->shouldBeCalledOnce()->willReturn($status);

    $queueManager = $this->prophesize(AhjoQueueManager::class);
    if ($queued) {
      $queueManager->addItemToAhjoQueue(AhjoQueue::MotionQueue, $queued, 'ahjo_motions')
        ->shouldBeCalledOnce()
        ->willReturn('1');
    }
    else {
      $queueManager->addItemToAhjoQueue(Argument::cetera())->shouldNotBeCalled();
    }

    $sut = new UpdateForm($ahjoProxy->reveal(), $queueManager->reveal());

    $formState = new FormState();
    $form = $sut->buildForm([], $formState);

    $this->assertEquals($type, $form['type']['#default_value']);
    $this->assertEquals($id, $form['id']['#default_value']);

    $formState->setValues([
      'type' => $type,
      'id' => $id,
    ]);

    $sut->submitForm($form, $formState);
  }

  /**
   * Data provider for testUpdateForm().
   *
   * @return array<string, array{array<string, mixed>, string, string, int, string|null, bool}>
   *   The test cases.
   */
  public static function provideUpdates(): array {
    $decision = [
      'type' => 'decision',
      'field_decision_native_id' => '{123}',
      'field_is_decision' => 1,
      'field_meeting_id' => 'U1',
    ];
    $motion = ['field_is_decision' => 0] + $decision;
    $meeting = ['type' => 'meeting', 'field_meeting_id' => 'U1'];

    return [
      'decision' => [$decision, 'decisions', '123', 1, NULL, TRUE],
      'missing decision' => [$decision, 'decisions', '123', 0, NULL, FALSE],
      'meeting' => [$meeting, 'meetings', 'U1', 1, 'U1', TRUE],
      'failed meeting' => [$meeting, 'meetings', 'U1', 4, NULL, FALSE],
      'motion' => [$motion, 'meetings', 'U1', 1, 'U1', TRUE],
      'motion without a meeting' => [['field_meeting_id' => NULL] + $motion, 'decisions', '123', 0, NULL, FALSE],
    ];
  }

}
