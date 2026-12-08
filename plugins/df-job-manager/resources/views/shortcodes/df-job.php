<article id='df-job-<?php echo $post->ID; ?>' class='df-job'>
    <h2><?php echo $post->post_title; ?></h2>

  <h3>Description</h3>
  <p> <?php echo $post->post_content; ?> </p>

  <ul class="list-styled">
    <?php if (isset($meta['ref_num'], $meta['ref_num'][0]) && $meta['ref_num'][0]) : ?>
    <li><strong>Reference Number: </strong> <?php echo $meta['ref_num'][0] ?></li>
    <?php endif?>

    <?php if (isset($meta['date_posted'], $meta['date_posted'][0]) && $meta['date_posted'][0]) : ?>
    <li><strong>Dated Posted: </strong> <?php echo $meta['date_posted'][0]; ?></li>
    <?php endif?>

    <?php if (isset($meta['valid_through'], $meta['valid_through'][0]) && $meta['valid_through'][0]) : ?>
    <li><strong>Valid Through: </strong> <?php echo $meta['valid_through'][0]; ?></li>
    <?php endif?>

    <?php if (isset($meta['industry'], $meta['industry'][0]) && $meta['industry'][0]) : ?>
    <li><strong>Industry: </strong> <?php echo $meta['industry'][0] ?></li>
    <?php endif?>

    <?php if (isset($meta['employment_type'], $meta['employment_type'][0]) && $meta['employment_type'][0]) : ?>
    <li><strong>Employment Type: </strong> <?php echo $this->container['job']->ucwords($meta['employment_type'][0]); ?></li>
    <?php endif?>


    <?php if ($salary = $this->container['job']->getSalaryText($post, $meta)) : ?>
    <li><strong>Salary: </strong> <?php echo $salary; ?></li>
    <?php endif?>

    <?php if ($location = $this->container['job']->getLocationText($post, $meta)) : ?>
    <li><strong>Location: </strong> <?php echo $location; ?> <a class='commute-link' href="https://maps.google.com/?daddr=<?php echo urlencode($location) ?>" target='_blank'>(Calculate Commute Time)</a></li>
    <?php endif?>

  </ul>



<?php if ($responsibilities = $this->container['job']->getRepeaterFieldSingleValues($meta, 'responsibilities', 'responsibility')) : ?>
  <h3>Responsibilities</h3>
  <ul class='list-styled'>
    <?php foreach ($responsibilities as $responsibility) : ?>
    <li><?php echo $responsibility; ?></li>
    <?php endforeach;?>

  </ul>
<?php endif;?>

<?php if ($education_requirements = $this->container['job']->getRepeaterFieldSingleValues($meta, 'education_requirements', 'education_requirement')) : ?>
  <h3>Educational requirements</h3>
  <ul class='list-styled'>
    <?php foreach ($education_requirements as $education_requirement) : ?>
    <li><?php echo $education_requirement; ?></li>
    <?php endforeach;?>

  </ul>
<?php endif;?>

<?php if ($experience_requirements = $this->container['job']->getRepeaterFieldSingleValues($meta, 'experience_requirements', 'experience_requirement')) : ?>
  <h3>Experience requirements</h3>
  <ul class='list-styled'>
    <?php foreach ($experience_requirements as $experience_requirement) : ?>
    <li><?php echo $experience_requirement; ?></li>
    <?php endforeach;?>

  </ul>
<?php endif;?>


<?php if ($skills = $this->container['job']->getRepeaterFieldSingleValues($meta, 'skills', 'skill')) : ?>
  <h3>Desired Skills</h3>
  <ul class='list-styled'>
    <?php foreach ($skills as $skill) : ?>
    <li><?php echo $skill; ?></li>
    <?php endforeach;?>

  </ul>
<?php endif;?>



<?php if ($qualifications = $this->container['job']->getRepeaterFieldSingleValues($meta, 'qualifications', 'qualification')) : ?>
  <h3>Qualifications</h3>
  <ul class='list-styled'>
    <?php foreach ($qualifications as $qualification) : ?>
    <li><?php echo $qualification; ?></li>
    <?php endforeach;?>

  </ul>
<?php endif;?>

<?php if ($attrs['show_apply_button']) : ?>
  <div class='<?php echo $attrs['button_container_class']; ?>'>
  <a class='job-apply-link <?php echo $attrs['button_classes']; ?>' href="<?php echo $this->container['settings']->get_form_url($post->ID) ?>">Apply Now</a>
  </div>
<?php endif ?>

</article>