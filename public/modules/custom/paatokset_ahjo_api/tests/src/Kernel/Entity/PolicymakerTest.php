<?php

declare(strict_types=1);

namespace Drupal\Tests\paatokset_ahjo_api\Kernel\Entity;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Url;
use Drupal\paatokset_ahjo_api\Entity\Policymaker;
use Drupal\Tests\paatokset_ahjo_api\Kernel\AhjoEntityKernelTestBase;

/**
 * Tests policymaker bundle class.
 */
class PolicymakerTest extends AhjoEntityKernelTestBase {

  /**
   * Tests bundle class.
   */
  public function testBundleClass(): void {
    /** @var \Drupal\Core\Entity\EntityStorageInterface $storage */
    $storage = $this->container->get(EntityTypeManagerInterface::class)
      ->getStorage('node');

    $policymaker = $storage->create([
      'type' => 'policymaker',
      'status' => '1',
      'langcode' => 'en',
      'title' => 'Test policymaker',
      'field_policymaker_id' => '123',
      'field_dm_org_name' => 'Test dm org name',
    ]);

    $this->assertInstanceOf(Policymaker::class, $policymaker);

    $policymaker->set('field_ahjo_title', 'Test override');
    $this->assertEquals('Test policymaker', $policymaker->getPolicymakerName());
    $this->assertEquals('Test override', $policymaker->getPolicymakerName(TRUE));

    $policymaker->set('field_policymaker_existing', '1');
    $this->assertTrue($policymaker->isActive());

    $policymaker->set('field_policymaker_existing', '0');
    $this->assertTrue(!$policymaker->isActive());

    $this->assertEquals('color-board', $policymaker->getPolicymakerClass());
    $policymaker->set('field_organization_type', 'Luottamushenkilö');
    $this->assertEquals('color-trustee', $policymaker->getPolicymakerClass());
    $policymaker->set('field_city_council_division', '123');
    $this->assertEquals('color-cabinet', $policymaker->getPolicymakerClass());
    $policymaker->set('field_organization_color_code', 'override');
    $this->assertEquals('override', $policymaker->getPolicymakerClass());

    $this->assertInstanceOf(Url::class, $policymaker->getDecisionsRoute('fi'));

    $this->installEntitySchema('ahjo_organization');
    $this->assertEmpty($policymaker->getOrganization());
    $this->container
      ->get(EntityTypeManagerInterface::class)
      ->getStorage('ahjo_organization')
      ->create([
        'id' => '123',
        'label' => 'Test organization',
      ])
      ->save();
    $this->assertNotEmpty($policymaker->getOrganization());
  }

  /**
   * Tests organization type label.
   */
  public function testGetOrganizationTypeLabel(): void {
    $storage = $this->container->get(EntityTypeManagerInterface::class)
      ->getStorage('node');

    $cases = [
      'Public officials' => ['field_organization_type' => 'Viranhaltija'],
      'Committees and boards' => ['field_organization_type' => 'Jaosto'],
      'City board divisions' => [
        'field_organization_type' => 'Jaosto',
        'field_city_council_division' => TRUE,
      ],
      'Custom type' => [
        'field_organization_type' => 'Viranhaltija',
        'field_custom_organization_type' => 'Custom type',
      ],
      // Types without a label fall back to the value from Ahjo.
      'Tiimi' => ['field_organization_type' => 'Tiimi'],
    ];

    foreach ($cases as $expected => $values) {
      $policymaker = $storage->create([
        'type' => 'policymaker',
        'title' => $expected,
      ] + $values);
      $this->assertInstanceOf(Policymaker::class, $policymaker);
      $this->assertEquals($expected, $policymaker->getOrganizationTypeLabel());
    }

    $policymaker = $storage->create(['type' => 'policymaker', 'title' => 'No type']);
    $this->assertInstanceOf(Policymaker::class, $policymaker);
    $this->assertNull($policymaker->getOrganizationTypeLabel());
  }

}
