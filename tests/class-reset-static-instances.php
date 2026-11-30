<?php
/**
 * Resets the instances cached in static properties before each test.
 *
 * WP_UnitTestCase restores hooks and rolls back the database after each test,
 * so an object cached for a form key in an earlier test must not be reused
 * when a later test gets the same post ID.
 */
class MWF_Test_Reset_Static_Instances implements \PHPUnit\Runner\BeforeTestHook {

	/**
	 * Static properties to reset.
	 *
	 * @var array
	 */
	protected $properties = array(
		array( 'MW_WP_Form_Data', 'Instances' ),
		array( 'MW_WP_Form_Validation_Rules', 'Instances' ),
		array( 'MW_WP_Form_Validation_Rules', 'validation_rules' ),
	);

	/**
	 * Reset the static properties to their default values.
	 *
	 * @param string $test Test name.
	 */
	public function executeBeforeTest( string $test ): void {
		foreach ( $this->properties as $property ) {
			if ( ! class_exists( $property[0] ) ) {
				continue;
			}

			$reflection = new ReflectionProperty( $property[0], $property[1] );
			$reflection->setAccessible( true );
			$reflection->setValue( null, $reflection->getDefaultValue() );
		}
	}
}
