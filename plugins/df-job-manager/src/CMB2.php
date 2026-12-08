<?php
namespace DF_JOB_MANAGER;

class CMB2
{
    protected $container;

    protected $defaults;

    function __construct($container)
    {
        $this->container = $container;
        $this->defaults  = $this->container['settings']->get_job_posting_defaults();
    }

    public function cmb2_admin_init()
    {
        $this->dateFields();
        $this->jobDetails();
        $this->jobLocation();
        $this->salaryDetails();
        $this->gravityForms();
    }

    public function gravityForms()
    {

        /**
         * Initiate the metabox
         */
        $cmb = new_cmb2_box(
            [
            'id'           => 'df-job-gf-fields',
            'title'        => __('Application Form - Gravityforms', 'cmb2'),
            'object_types' => ['df-job'], // Post type
            'context'      => 'normal',
            'priority'     => 'high',
            'show_names'   => true, // Show field names on the left
            // 'cmb_styles' => false, // false to disable the CMB stylesheet
            // 'closed'     => true, // Keep the metabox closed by default
            ]
        );

        $cmb->add_field(
            [
            'name'    => 'Enable Custom Gravity Form',
            'desc'    => 'Select yes if you want to use a gravity form other than the default gravity form via the settings for job applications',
            'id'      => '_enable_custom_gf',
            'type'    => 'select',
            'default' => 'no',
            'options' => [
                'yes' => 'Yes',
                'no'  => 'No',
            ],
            ]
        );

        $cmb->add_field(
            [
            'name'             => 'Custom Gravity Form',
            'desc'             => 'Select the custom gravity form',
            'id'               => '_application_gf',
            'type'             => 'select',
            'show_option_none' => true,
            'default'          => '',
            'options'          => $this->container['gf']->get_list(),
            'attributes'       => [
                'required'               => true,
                'data-conditional-id'    => '_enable_custom_gf',
                'data-conditional-value' => 'yes',
            ],
            ]
        );

        $cmb->add_field(
            [
            'name'       => 'Custom Form Job ID Field',
            'desc'       => 'Enter the ID of the field from the custom gravity form which represents the job_id',
            'default'    => '',
            'id'         => '_gf_form_job_id',
            'type'       => 'text',
            'attributes' => [
                'required'               => true,
                'data-conditional-id'    => '_enable_custom_gf',
                'data-conditional-value' => 'yes',
            ],
            ]
        );
    }

    public function render_employment_type($field_args, $field)
    {
        $types = [
            'FULL_TIME'  => 'green',
            'PART_TIME'  => 'red',
            'CONTRACTOR' => 'blue',
            'TEMPORARY'  => 'orange',
            'INTERN'     => 'pink',
            'VOLUNTEER'  => 'purple',
            'PER_DIEM'   => 'violet',
            'OTHER'      => 'black',
        ];
        $color = 'black';
        if (isset($types[$field->value])) {
            $color = $types[$field->value];
        }

        echo "<span style='background-color:{$color};color:white;padding:5px 10px'>" . $this->container['job']->ucwords($field->value) . '</span>';
    }

    public function salaryDetails()
    {
        /**
         * Initiate the metabox
         */
        $cmb = new_cmb2_box(
            [
            'id'           => 'salary-details',
            'title'        => __('Salary Details', 'cmb2'),
            'object_types' => ['df-job'], // Post type
            'context'      => 'normal',
            'priority'     => 'high',
            'show_names'   => true, // Show field names on the left
            // 'cmb_styles' => false, // false to disable the CMB stylesheet
            // 'closed'     => true, // Keep the metabox closed by default
            ]
        );

        $cmb->add_field(
            [
            'name'             => 'Currency',
            'desc'             => '',
            'id'               => 'currency',
            'type'             => 'select',
            'show_option_none' => true,
            'default'          => isset($this->defaults['default_currency']) ? $this->defaults['default_currency'] : '',
            'options'          => array_merge(['' => 'Select One'], Currencies::get()),
            ]
        );

        $cmb->add_field(
            [
            'name'    => 'Salary',
            'desc'    => 'Exact amount. This is optional.',
            'default' => '',
            'id'      => 'salary',
            'type'    => 'text',
            ]
        );

        $cmb->add_field(
            [
            'name'    => 'Minimum Salary',
            'desc'    => 'Minimum salary amount. This can be used with Maximum Salary to indicate a salary range.',
            'default' => '',
            'id'      => 'min_salary',
            'type'    => 'text',
            ]
        );

        $cmb->add_field(
            [
            'name'    => 'Maximum Salary',
            'desc'    => 'Maximum salary amount. This can be used with Minimum salary to indicate a salary range.',
            'default' => '',
            'id'      => 'max_salary',
            'type'    => 'text',
            ]
        );

        $salary_duration_types = $this->container['job']->get_salary_duration_types(true);

        $cmb->add_field(
            [
            'name'    => 'Salary Duration Unit',
            'desc'    => 'Duration of Salary (e.g) hour, day, week, two weeks, month, year).',
            'default' => isset($this->defaults['salary_duration']) ? $this->defaults['salary_duration'] : '',
            'id'      => 'salary_duration_unit',
            'type'    => 'select',
            'options' => $salary_duration_types,
            ]
        );
    }

    protected function dateFields()
    {

        /**
         * Initiate the metabox
         */
        $cmb = new_cmb2_box(
            [
            'id'           => 'date_fields',
            'title'        => __('Date Fields', 'cmb2'),
            'object_types' => ['df-job'], // Post type
            'context'      => 'normal',
            'priority'     => 'high',
            'show_names'   => true, // Show field names on the left
            // 'cmb_styles' => false, // false to disable the CMB stylesheet
            // 'closed' => true, // Keep the metabox closed by default
            ]
        );

        $cmb->add_field(
            [
            'name'        => 'Date Posted',
            'id'          => 'date_posted',
            'type'        => 'text_date',
            'date_format' => 'Y-m-d',
            'column'      => [
                'position' => 2,
                'name'     => 'Posted On',
            ],
            'description' => 'Publication date for the job posting.',
            ]
        );

        $cmb->add_field(
            [
            'name'        => 'Valid Through',
            'id'          => 'valid_through',
            'type'        => 'text_date',
            'date_format' => 'Y-m-d',
            'description' => 'The date after when the job is not valid.',
            'column'      => [
                'position' => 3,
                'name'     => 'Expires',
            ],
            ]
        );

    }

    protected function jobDetails()
    {
        /**
         * Initiate the metabox
         */
        $cmb = new_cmb2_box(
            [
            'id'           => 'test_metabox',
            'title'        => __('Job Details', 'cmb2'),
            'object_types' => ['df-job'], // Post type
            'context'      => 'normal',
            'priority'     => 'high',
            'show_names'   => true, // Show field names on the left
            // 'cmb_styles' => false, // false to disable the CMB stylesheet
            // 'closed' => true, // Keep the metabox closed by default
            ]
        );

        $cmb->add_field(
            [
            'name'    => 'Reference Number',
            'desc'    => 'Add the job reference number internal to your organization.',
            'default' => '',
            'id'      => 'ref_num',
            'type'    => 'text',
            ]
        );

        $cmb->add_field(
            [
            'name'    => 'Industry',
            'desc'    => 'The industry associated with the job position.',
            'default' => '',
            'id'      => 'industry',
            'type'    => 'text',
            ]
        );

        $employment_types = $this->container['job']->get_employment_types(true);

        $cmb->add_field(
            [
            'name'       => 'Employment Type',
            'desc'       => 'Type of employment (e.g. full-time, part-time, contract, temporary, seasonal, internship)',
            'default'    => isset($this->defaults['employment_type']) ? $this->defaults['employment_type'] : '',
            'id'         => 'employment_type',
            'type'       => 'select',
            'column'     => [
                'position' => 2,
                'name'     => 'Type',
            ],
            'options'    => $employment_types,
            'display_cb' => [$this, 'render_employment_type'],
            ]
        );

        // Job Benefits
        $jobBenefits = $cmb->add_field(
            [
            'id'          => 'job-benefits',
            'type'        => 'group',
            'description' => __('Description of benefits associated with the job', 'cmb2'),
            // 'repeatable'  => false, // use false if you want non-repeatable group
            'options'     => [
                'group_title'   => __('Job Benefits', 'cmb2'), // since version 1.1.4, {#} gets replaced by row number
                'add_button'    => __('Add Another Benefit', 'cmb2'),
                'remove_button' => __('Remove Benefit', 'cmb2'),
                'sortable'      => true, // beta
                'closed'        => true, // true to have the groups closed by default
            ],
            ]
        );

        $cmb->add_group_field(
            $jobBenefits, [
            'name'    => 'Benefit',
            'desc'    => '',
            'default' => '',
            'id'      => 'benefit',
            'type'    => 'text',
            ]
        );

        // Qualifications
        $qualifications = $cmb->add_field(
            [
            'id'          => 'qualificiations',
            'type'        => 'group',
            'description' => __('Specific qualifications required for this role or Occupation.', 'cmb2'),
            // 'repeatable'  => false, // use false if you want non-repeatable group
            'options'     => [
                'group_title'   => __('Qualifications', 'cmb2'), // since version 1.1.4, {#} gets replaced by row number
                'add_button'    => __('Add Another Qualification', 'cmb2'),
                'remove_button' => __('Remove Qualification', 'cmb2'),
                'sortable'      => true, // beta
                'closed'        => true, // true to have the groups closed by default
            ],
            ]
        );

        $cmb->add_group_field(
            $qualifications, [
            'name'    => 'Qualification',
            'desc'    => '',
            'default' => '',
            'id'      => 'qualification',
            'type'    => 'text',
            ]
        );

        $educationRequirement = $cmb->add_field(
            [
            'id'          => 'education_requirements',
            'type'        => 'group',
            'description' => __('Educational background needed for the position or Occupation.', 'cmb2'),
            // 'repeatable'  => false, // use false if you want non-repeatable group
            'options'     => [
                'group_title'   => __('Education Requirements', 'cmb2'), // since version 1.1.4, {#} gets replaced by row number
                'add_button'    => __('Add Another Requirement', 'cmb2'),
                'remove_button' => __('Remove Requirement', 'cmb2'),
                'sortable'      => true, // beta
                'closed'        => true, // true to have the groups closed by default
            ],
            ]
        );

        $cmb->add_group_field(
            $educationRequirement, [
            'name'    => 'Requirement',
            'desc'    => '',
            'default' => '',
            'id'      => 'education_requirement',
            'type'    => 'text',
            ]
        );

        // experience
        $experienceRequirement = $cmb->add_field(
            [
            'id'          => 'experience_requirements',
            'type'        => 'group',
            'description' => __('Experience needed for the position or Occupation.', 'cmb2'),
            // 'repeatable'  => false, // use false if you want non-repeatable group
            'options'     => [
                'group_title'   => __('Experience Requirements', 'cmb2'), // since version 1.1.4, {#} gets replaced by row number
                'add_button'    => __('Add Another Requirement', 'cmb2'),
                'remove_button' => __('Remove Requirement', 'cmb2'),
                'sortable'      => true, // beta
                'closed'        => true, // true to have the groups closed by default
            ],
            ]
        );

        $cmb->add_group_field(
            $experienceRequirement, [
            'name'    => 'Requirement',
            'desc'    => '',
            'default' => '',
            'id'      => 'experience_requirement',
            'type'    => 'text',
            ]
        );

        // Responsibilities
        $responsibilities = $cmb->add_field(
            [
            'id'          => 'responsibilities',
            'type'        => 'group',
            'description' => __('Responsibilities to be fulfilled in this role.', 'cmb2'),
            // 'repeatable'  => false, // use false if you want non-repeatable group
            'options'     => [
                'group_title'   => __('Responsibilities', 'cmb2'), // since version 1.1.4, {#} gets replaced by row number
                'add_button'    => __('Add Another Resposibility', 'cmb2'),
                'remove_button' => __('Remove Resposibility', 'cmb2'),
                'sortable'      => true, // beta
                'closed'        => true, // true to have the groups closed by default
            ],
            ]
        );

        $cmb->add_group_field(
            $responsibilities, [
            'name'    => 'Resposibility',
            'desc'    => '',
            'default' => '',
            'id'      => 'responsibility',
            'type'    => 'text',
            ]
        );

        // Skills
        $skills = $cmb->add_field(
            [
            'id'          => 'skills',
            'type'        => 'group',
            'description' => __('Skills required to fulfill this role.', 'cmb2'),
            // 'repeatable'  => false, // use false if you want non-repeatable group
            'options'     => [
                'group_title'   => __('Skills', 'cmb2'), // since version 1.1.4, {#} gets replaced by row number
                'add_button'    => __('Add Another Skill', 'cmb2'),
                'remove_button' => __('Remove Skill', 'cmb2'),
                'sortable'      => true, // beta
                'closed'        => true, // true to have the groups closed by default
            ],
            ]
        );

        $cmb->add_group_field(
            $skills, [
            'name'    => 'Skill',
            'desc'    => '',
            'default' => '',
            'id'      => 'skill',
            'type'    => 'text',
            ]
        );

    }

    protected function jobLocation()
    {

        /**
         * Initiate the metabox
         */
        $cmb = new_cmb2_box(
            [
            'id'           => 'job_location',
            'title'        => __('Job Location', 'cmb2'),
            'object_types' => ['df-job'], // Post type
            'context'      => 'normal',
            'priority'     => 'high',
            'show_names'   => true, // Show field names on the left
            // 'cmb_styles' => false, // false to disable the CMB stylesheet
            // 'closed'     => true, // Keep the metabox closed by default
            ]
        );

        $cmb->add_field(
            [
            'name'    => 'Address',
            'desc'    => '',
            'default' => '',
            'id'      => 'address',
            'type'    => 'text',
            // 'column' => true,
            ]
        );

        $cmb->add_field(
            [
            'name'    => 'Locality',
            'desc'    => '',
            'default' => '',
            'id'      => 'locality',
            'type'    => 'text',
            // 'column' => true,
            ]
        );

        $cmb->add_field(
            [
            'name'    => 'Region',
            'desc'    => '',
            'default' => '',
            'id'      => 'region',
            'type'    => 'text',
            // 'column' => true,
            ]
        );

        $cmb->add_field(
            [
            'name'    => 'Postal Code',
            'desc'    => '',
            'default' => '',
            'id'      => 'postal_code',
            'type'    => 'text',
            // 'column' => true,
            ]
        );

        $cmb->add_field(
            [
            'name'             => 'Country',
            'desc'             => '',
            'id'               => 'country',
            'type'             => 'select',
            'show_option_none' => true,
            'default'          => 'AU',
            'options'          => Countries::get(),
            // 'column' => true,
            ]
        );

    }
}
