<?php
/**
 * The Schema.org types that make sense for a local business.
 *
 * @package Seooptimierung\Toolkit
 */

declare(strict_types=1);

namespace Seooptimierung\Toolkit\Schema;

/**
 * Schema.org subtypes of LocalBusiness, grouped the way Schema.org groups
 * them, for the "Business type" dropdown. Every key is a real Schema.org
 * type name, so whatever is picked is emitted verbatim as the node's
 * "@type".
 */
final class LocalBusinessTypes {

	/**
	 * Group label => type name => human label.
	 *
	 * @return array<string,array<string,string>>
	 */
	public static function groups(): array {
		return array(
			__( 'General', 'cyrus-seo-toolkit' )        => array(
				'LocalBusiness'            => __( 'Local business (generic)', 'cyrus-seo-toolkit' ),
				'ProfessionalService'      => __( 'Professional service', 'cyrus-seo-toolkit' ),
				'EmploymentAgency'         => __( 'Employment agency', 'cyrus-seo-toolkit' ),
				'GovernmentOffice'         => __( 'Government office', 'cyrus-seo-toolkit' ),
				'InternetCafe'             => __( 'Internet café', 'cyrus-seo-toolkit' ),
				'Library'                  => __( 'Library', 'cyrus-seo-toolkit' ),
				'RecyclingCenter'          => __( 'Recycling center', 'cyrus-seo-toolkit' ),
				'SelfStorage'              => __( 'Self storage', 'cyrus-seo-toolkit' ),
				'ChildCare'                => __( 'Child care', 'cyrus-seo-toolkit' ),
				'AnimalShelter'            => __( 'Animal shelter', 'cyrus-seo-toolkit' ),
				'DryCleaningOrLaundry'     => __( 'Dry cleaning or laundry', 'cyrus-seo-toolkit' ),
				'TouristInformationCenter' => __( 'Tourist information center', 'cyrus-seo-toolkit' ),
			),
			__( 'Food and drink', 'cyrus-seo-toolkit' ) => array(
				'FoodEstablishment'  => __( 'Food establishment (generic)', 'cyrus-seo-toolkit' ),
				'Restaurant'         => __( 'Restaurant', 'cyrus-seo-toolkit' ),
				'CafeOrCoffeeShop'   => __( 'Café or coffee shop', 'cyrus-seo-toolkit' ),
				'Bakery'             => __( 'Bakery', 'cyrus-seo-toolkit' ),
				'BarOrPub'           => __( 'Bar or pub', 'cyrus-seo-toolkit' ),
				'Brewery'            => __( 'Brewery', 'cyrus-seo-toolkit' ),
				'Distillery'         => __( 'Distillery', 'cyrus-seo-toolkit' ),
				'Winery'             => __( 'Winery', 'cyrus-seo-toolkit' ),
				'FastFoodRestaurant' => __( 'Fast food restaurant', 'cyrus-seo-toolkit' ),
				'IceCreamShop'       => __( 'Ice cream shop', 'cyrus-seo-toolkit' ),
			),
			__( 'Legal and financial', 'cyrus-seo-toolkit' ) => array(
				'LegalService'      => __( 'Legal service', 'cyrus-seo-toolkit' ),
				'Attorney'          => __( 'Attorney', 'cyrus-seo-toolkit' ),
				'Notary'            => __( 'Notary', 'cyrus-seo-toolkit' ),
				'FinancialService'  => __( 'Financial service', 'cyrus-seo-toolkit' ),
				'AccountingService' => __( 'Accounting service', 'cyrus-seo-toolkit' ),
				'BankOrCreditUnion' => __( 'Bank or credit union', 'cyrus-seo-toolkit' ),
				'InsuranceAgency'   => __( 'Insurance agency', 'cyrus-seo-toolkit' ),
				'AutomatedTeller'   => __( 'Automated teller (ATM)', 'cyrus-seo-toolkit' ),
			),
			__( 'Health and medical', 'cyrus-seo-toolkit' ) => array(
				'MedicalBusiness' => __( 'Medical business (generic)', 'cyrus-seo-toolkit' ),
				'Physician'       => __( 'Physician', 'cyrus-seo-toolkit' ),
				'Dentist'         => __( 'Dentist', 'cyrus-seo-toolkit' ),
				'MedicalClinic'   => __( 'Medical clinic', 'cyrus-seo-toolkit' ),
				'Pharmacy'        => __( 'Pharmacy', 'cyrus-seo-toolkit' ),
				'Optician'        => __( 'Optician', 'cyrus-seo-toolkit' ),
				'Physiotherapy'   => __( 'Physiotherapy', 'cyrus-seo-toolkit' ),
				'DietNutrition'   => __( 'Diet and nutrition', 'cyrus-seo-toolkit' ),
				'Hospital'        => __( 'Hospital', 'cyrus-seo-toolkit' ),
				'CommunityHealth' => __( 'Community health', 'cyrus-seo-toolkit' ),
				'PlasticSurgery'  => __( 'Plastic surgery', 'cyrus-seo-toolkit' ),
				'Psychiatric'     => __( 'Psychiatric', 'cyrus-seo-toolkit' ),
				'Dermatology'     => __( 'Dermatology', 'cyrus-seo-toolkit' ),
				'Pediatric'       => __( 'Pediatric', 'cyrus-seo-toolkit' ),
				'Podiatric'       => __( 'Podiatric', 'cyrus-seo-toolkit' ),
			),
			__( 'Beauty, wellness and sport', 'cyrus-seo-toolkit' ) => array(
				'HealthAndBeautyBusiness' => __( 'Health and beauty business (generic)', 'cyrus-seo-toolkit' ),
				'HairSalon'               => __( 'Hair salon', 'cyrus-seo-toolkit' ),
				'BeautySalon'             => __( 'Beauty salon', 'cyrus-seo-toolkit' ),
				'NailSalon'               => __( 'Nail salon', 'cyrus-seo-toolkit' ),
				'DaySpa'                  => __( 'Day spa', 'cyrus-seo-toolkit' ),
				'TattooParlor'            => __( 'Tattoo parlor', 'cyrus-seo-toolkit' ),
				'HealthClub'              => __( 'Health club', 'cyrus-seo-toolkit' ),
				'ExerciseGym'             => __( 'Gym', 'cyrus-seo-toolkit' ),
				'SportsClub'              => __( 'Sports club', 'cyrus-seo-toolkit' ),
				'SportsActivityLocation'  => __( 'Sports activity location', 'cyrus-seo-toolkit' ),
				'GolfCourse'              => __( 'Golf course', 'cyrus-seo-toolkit' ),
				'TennisComplex'           => __( 'Tennis complex', 'cyrus-seo-toolkit' ),
				'BowlingAlley'            => __( 'Bowling alley', 'cyrus-seo-toolkit' ),
				'PublicSwimmingPool'      => __( 'Public swimming pool', 'cyrus-seo-toolkit' ),
				'SkiResort'               => __( 'Ski resort', 'cyrus-seo-toolkit' ),
				'StadiumOrArena'          => __( 'Stadium or arena', 'cyrus-seo-toolkit' ),
			),
			__( 'Home, construction and trades', 'cyrus-seo-toolkit' ) => array(
				'HomeAndConstructionBusiness' => __( 'Home and construction business (generic)', 'cyrus-seo-toolkit' ),
				'GeneralContractor'           => __( 'General contractor', 'cyrus-seo-toolkit' ),
				'Electrician'                 => __( 'Electrician', 'cyrus-seo-toolkit' ),
				'Plumber'                     => __( 'Plumber', 'cyrus-seo-toolkit' ),
				'HVACBusiness'                => __( 'Heating and air conditioning (HVAC)', 'cyrus-seo-toolkit' ),
				'RoofingContractor'           => __( 'Roofing contractor', 'cyrus-seo-toolkit' ),
				'HousePainter'                => __( 'House painter', 'cyrus-seo-toolkit' ),
				'Locksmith'                   => __( 'Locksmith', 'cyrus-seo-toolkit' ),
				'MovingCompany'               => __( 'Moving company', 'cyrus-seo-toolkit' ),
			),
			__( 'Real estate and travel', 'cyrus-seo-toolkit' ) => array(
				'RealEstateAgent' => __( 'Real estate agent', 'cyrus-seo-toolkit' ),
				'TravelAgency'    => __( 'Travel agency', 'cyrus-seo-toolkit' ),
				'LodgingBusiness' => __( 'Lodging business (generic)', 'cyrus-seo-toolkit' ),
				'Hotel'           => __( 'Hotel', 'cyrus-seo-toolkit' ),
				'Motel'           => __( 'Motel', 'cyrus-seo-toolkit' ),
				'Hostel'          => __( 'Hostel', 'cyrus-seo-toolkit' ),
				'BedAndBreakfast' => __( 'Bed and breakfast', 'cyrus-seo-toolkit' ),
				'Resort'          => __( 'Resort', 'cyrus-seo-toolkit' ),
				'Campground'      => __( 'Campground', 'cyrus-seo-toolkit' ),
				'VacationRental'  => __( 'Vacation rental', 'cyrus-seo-toolkit' ),
			),
			__( 'Shops', 'cyrus-seo-toolkit' )          => array(
				'Store'                => __( 'Store (generic)', 'cyrus-seo-toolkit' ),
				'GroceryStore'         => __( 'Grocery store', 'cyrus-seo-toolkit' ),
				'ConvenienceStore'     => __( 'Convenience store', 'cyrus-seo-toolkit' ),
				'ClothingStore'        => __( 'Clothing store', 'cyrus-seo-toolkit' ),
				'ShoeStore'            => __( 'Shoe store', 'cyrus-seo-toolkit' ),
				'JewelryStore'         => __( 'Jewelry store', 'cyrus-seo-toolkit' ),
				'ElectronicsStore'     => __( 'Electronics store', 'cyrus-seo-toolkit' ),
				'ComputerStore'        => __( 'Computer store', 'cyrus-seo-toolkit' ),
				'MobilePhoneStore'     => __( 'Mobile phone store', 'cyrus-seo-toolkit' ),
				'FurnitureStore'       => __( 'Furniture store', 'cyrus-seo-toolkit' ),
				'HomeGoodsStore'       => __( 'Home goods store', 'cyrus-seo-toolkit' ),
				'HardwareStore'        => __( 'Hardware store', 'cyrus-seo-toolkit' ),
				'GardenStore'          => __( 'Garden store', 'cyrus-seo-toolkit' ),
				'Florist'              => __( 'Florist', 'cyrus-seo-toolkit' ),
				'BookStore'            => __( 'Book store', 'cyrus-seo-toolkit' ),
				'ToyStore'             => __( 'Toy store', 'cyrus-seo-toolkit' ),
				'PetStore'             => __( 'Pet store', 'cyrus-seo-toolkit' ),
				'BikeStore'            => __( 'Bike store', 'cyrus-seo-toolkit' ),
				'SportingGoodsStore'   => __( 'Sporting goods store', 'cyrus-seo-toolkit' ),
				'LiquorStore'          => __( 'Liquor store', 'cyrus-seo-toolkit' ),
				'DepartmentStore'      => __( 'Department store', 'cyrus-seo-toolkit' ),
				'ShoppingCenter'       => __( 'Shopping center', 'cyrus-seo-toolkit' ),
				'OfficeEquipmentStore' => __( 'Office equipment store', 'cyrus-seo-toolkit' ),
				'WholesaleStore'       => __( 'Wholesale store', 'cyrus-seo-toolkit' ),
			),
			__( 'Automotive', 'cyrus-seo-toolkit' )     => array(
				'AutomotiveBusiness' => __( 'Automotive business (generic)', 'cyrus-seo-toolkit' ),
				'AutoRepair'         => __( 'Auto repair', 'cyrus-seo-toolkit' ),
				'AutoBodyShop'       => __( 'Auto body shop', 'cyrus-seo-toolkit' ),
				'AutoDealer'         => __( 'Auto dealer', 'cyrus-seo-toolkit' ),
				'AutoRental'         => __( 'Auto rental', 'cyrus-seo-toolkit' ),
				'AutoWash'           => __( 'Car wash', 'cyrus-seo-toolkit' ),
				'AutoPartsStore'     => __( 'Auto parts store', 'cyrus-seo-toolkit' ),
				'GasStation'         => __( 'Gas station', 'cyrus-seo-toolkit' ),
				'MotorcycleDealer'   => __( 'Motorcycle dealer', 'cyrus-seo-toolkit' ),
				'MotorcycleRepair'   => __( 'Motorcycle repair', 'cyrus-seo-toolkit' ),
				'TireShop'           => __( 'Tire shop', 'cyrus-seo-toolkit' ),
			),
			__( 'Entertainment and media', 'cyrus-seo-toolkit' ) => array(
				'EntertainmentBusiness' => __( 'Entertainment business (generic)', 'cyrus-seo-toolkit' ),
				'MovieTheater'          => __( 'Movie theater', 'cyrus-seo-toolkit' ),
				'NightClub'             => __( 'Night club', 'cyrus-seo-toolkit' ),
				'ArtGallery'            => __( 'Art gallery', 'cyrus-seo-toolkit' ),
				'AmusementPark'         => __( 'Amusement park', 'cyrus-seo-toolkit' ),
				'ComedyClub'            => __( 'Comedy club', 'cyrus-seo-toolkit' ),
				'Casino'                => __( 'Casino', 'cyrus-seo-toolkit' ),
				'RadioStation'          => __( 'Radio station', 'cyrus-seo-toolkit' ),
				'TelevisionStation'     => __( 'Television station', 'cyrus-seo-toolkit' ),
			),
			__( 'Emergency services', 'cyrus-seo-toolkit' ) => array(
				'EmergencyService' => __( 'Emergency service (generic)', 'cyrus-seo-toolkit' ),
				'FireStation'      => __( 'Fire station', 'cyrus-seo-toolkit' ),
				'PoliceStation'    => __( 'Police station', 'cyrus-seo-toolkit' ),
			),
		);
	}

	/**
	 * Flat type name => human label, across all groups.
	 *
	 * @return array<string,string>
	 */
	public static function all(): array {
		$all = array();

		foreach ( self::groups() as $types ) {
			$all = array_merge( $all, $types );
		}

		return $all;
	}
}
