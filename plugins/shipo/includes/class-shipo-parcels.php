<?php
/**
 * Handles parcels
 */
class Shipo_Parcels {

    private $volumetricDivisor = 6000; // Volumetric divisor, in cm³ per kilogram
    private $maxWeight = 30; // Maximum weight, in kilograms

    private $items = [];

    /**
     * Constructor
     * 
     * @param array $items
     * @return void
     */
    public function __construct($items) {
        $this->items = $items;
    }

    /**
     * Prepare to groupping on multiple parcels
     * 
     * @return array
     */
    public function prepare() {
        $parcels = [];
        $contents = "";

        foreach ($this->items as $cart_item) {
            
            if(isset($cart_item['data'])) {
                $product = $cart_item['data'];
            }
            else {
                $product = $cart_item->get_product();
            }
 
            $contents .= $product->get_name() . "\n";
            $length = $this->normalizeDimensionToCm($product->get_length());
            $width = $this->normalizeDimensionToCm($product->get_width());
            $height = $this->normalizeDimensionToCm($product->get_height());
            $declaredWeight = (float) wc_get_weight($product->get_weight(), 'kg');
            $weight = $this->normalizeWeightToKg($product->get_weight());
            $quantity = $cart_item['quantity'];
        
            for ($i = 0; $i < $quantity; $i++) {
                if (empty($length) || empty($width) || empty($height) || empty($weight)) {
                    continue;
                }

                $calculatedWeight = $this->calculateVolume($length, $width, $height, $weight);

                if ($calculatedWeight > $this->maxWeight && get_option('shipo_rewrite_product_weight') == 'yes') {
                    $calculatedWeight = 1;
                }

                $parcels[] = [
                    'length' => $length,
                    'width' => $width,
                    'height' => $height,
                    'declared_weight' => $declaredWeight,
                    'weight' => $calculatedWeight
                ];
            }
        }

        return [
            'contents' => $contents,
            'parcels' => $this->groupParcelsByWeight($parcels)
        ];
    }

    /**
     * Convert a WooCommerce product weight to kilograms for API requests.
     *
     * @param mixed $weight Product weight in the store's configured unit.
     * @return float Product weight in kilograms, with a minimum of 1 kg.
     */
    private function normalizeWeightToKg($weight) {
        $weightInKg = (float) wc_get_weight($weight, 'kg');

        return $weightInKg > 0 && $weightInKg < 1 ? 1.0 : $weightInKg;
    }

    /**
     * Convert a WooCommerce product dimension to centimetres for API requests.
     *
     * The volumetric divisor is expressed in cm³ per kilogram, so a store
     * configured in mm, m or inches would otherwise feed both the volumetric
     * weight calculation and the parcel payload values in the wrong unit.
     *
     * @param mixed $dimension Product dimension in the store's configured unit.
     * @return float Product dimension in centimetres.
     */
    private function normalizeDimensionToCm($dimension) {
        return (float) wc_get_dimension($dimension, 'cm');
    }

    /**
     * Group parcels by weight and sum dimensions for each group
     * 
     * @param array $parcels Array of parcel data including weight and dimensions
     * @return array Grouped parcels with summed dimensions
     */
    private function groupParcelsByWeight($parcels) {
        // Sort parcels by weight in descending order
        usort($parcels, function($a, $b) {
            return $b['weight'] - $a['weight'];
        });
        
        $groups = [];
        $currentGroup = [];
        $currentWeight = 0;
        $currentDeclaredWeight = 0;
        $currentLength = 0;
        $currentWidth = 0;
        $currentHeight = 0;
        
        // Process each parcel
        foreach ($parcels as $parcel) {
            $parcelWeight = $parcel['weight'];
            
            // If this single parcel exceeds max weight, it needs its own group
            if ($parcelWeight > $this->maxWeight) {
                // Create a group with just this parcel
                $adjustDimensions = $this->adjustDimensionsForWeight($parcel['length'], $parcel['width'], $parcel['height'], $parcelWeight);
                $groups[] = [
                    // 'parcels' => [$parcel],
                    'length' => $adjustDimensions['length'],
                    'width' => $adjustDimensions['width'],
                    'height' => $adjustDimensions['height'],
                    'declared_weight' => $parcel['declared_weight'],
                    'weight' => $parcelWeight,
                    // 'initial_dimension' => [
                    //     'length' => $parcel['length'],
                    //     'width' => $parcel['width'],
                    //     'height' => $parcel['height'],
                    //     'weight' => $parcelWeight,
                    // ]
                ];
                continue;
            }
            
            // If adding this parcel would exceed max weight, start a new group
            if ($currentWeight + $parcelWeight > $this->maxWeight) {
                // Save the current group with its summed dimensions
                $adjustDimensions = $this->adjustDimensionsForWeight($currentLength, $currentWidth, $currentHeight, $currentWeight);
                $groups[] = [
                    // 'parcels' => $currentGroup,
                    'length' => $adjustDimensions['length'],
                    'width' => $adjustDimensions['width'],
                    'height' => $adjustDimensions['height'],
                    'declared_weight' => $currentDeclaredWeight,
                    'weight' => $currentWeight,
                    // 'initial_dimension' => [
                    //     'length' => $currentLength,
                    //     'width' => $currentWidth,
                    //     'height' => $currentHeight,
                    //     'weight' => $currentWeight,
                    // ]
                ];
                
                // Start a new group with this parcel
                $currentGroup = [$parcel];
                $currentWeight = $parcelWeight;
                $currentDeclaredWeight = $parcel['declared_weight'];
                $currentLength = $parcel['length'];
                $currentWidth = $parcel['width'];
                $currentHeight = $parcel['height'];
            } else {
                // Add to current group
                $currentGroup[] = $parcel;
                $currentWeight += $parcelWeight;
                $currentDeclaredWeight += $parcel['declared_weight'];
                $currentLength += $parcel['length'];
                $currentWidth += $parcel['width'];
                $currentHeight += $parcel['height'];
            }
        }
        
        // Don't forget to add the last group if not empty
        if (!empty($currentGroup)) {
            $adjustDimensions = $this->adjustDimensionsForWeight($currentLength, $currentWidth, $currentHeight, $currentWeight);
            $groups[] = [
                // 'parcels' => $currentGroup,
                'length' => $adjustDimensions['length'],
                'width' => $adjustDimensions['width'],
                'height' => $adjustDimensions['height'],
                'declared_weight' => $currentDeclaredWeight,
                'weight' => $currentWeight,
                // 'initial_dimension' => [
                //     'length' => $currentLength,
                //     'width' => $currentWidth,
                //     'height' => $currentHeight,
                //     'weight' => $currentWeight,
                // ]
            ];
        }
        
        return $groups;
    }

    /**
     * Calculate volume of parcel based on dimensions and weight and return higher of the two
     * @param mixed $length
     * @param mixed $width
     * @param mixed $height
     * @param mixed $weight
     */
    private function calculateVolume($length, $width, $height, $weight) {
        // Calculate volumetric weight and higher weight
        $volumetric = (int)ceil(($length * $width * $height) / $this->volumetricDivisor);

        // Return higher weight
        $higher     = (int)ceil(max($volumetric, $weight));

        // Return weight
        return $weight > 0 ? $higher : $weight;        
    }

    /**
     * Adjust dimensions for weight to fit within max weight
     * @param mixed $length
     * @param mixed $width
     * @param mixed $height
     * @param mixed $targetWeight
     * @return array{height: mixed, length: mixed, width: mixed}
     */
    private function adjustDimensionsForWeight($length, $width, $height, $targetWeight) {
        // Calculate original volume
        $originalVolume = $length * $width * $height;

        // Nothing to scale against when a side is missing – hand the
        // dimensions back as whole numbers so the payload stays valid.
        if ($originalVolume <= 0) {
            return [
                'length' => $this->toWholeDimension($length),
                'width' => $this->toWholeDimension($width),
                'height' => $this->toWholeDimension($height)
            ];
        }

        // Calculate target volume based on desired weight
        $targetVolume = (int)$targetWeight * (int)$this->volumetricDivisor;

        // Calculate scaling factor to adjust dimensions proportionally
        $scalingFactor = pow($targetVolume / $originalVolume, 1/3);

        // Apply scaling factor to all dimensions, never growing the parcel
        // beyond the dimensions we were handed.
        return [
            'length' => $this->toWholeDimension(min($length * $scalingFactor, $length)),
            'width' => $this->toWholeDimension(min($width * $scalingFactor, $width)),
            'height' => $this->toWholeDimension(min($height * $scalingFactor, $height))
        ];
    }

    /**
     * Reduce a dimension to the whole centimetres the API accepts.
     *
     * The API rejects fractional dimensions, and both sources feeding this
     * class can produce them: the proportional scaling above, and the raw
     * WooCommerce product dimensions, which are free-text and get summed per
     * parcel group. Rounding down keeps a scaled parcel at or below the
     * volume we aimed for instead of pushing its volumetric weight back over
     * the target; 1 is the smallest value a side may take, since a zero
     * dimension is rejected just like a fractional one.
     *
     * @param mixed $value Dimension in centimetres.
     * @return int Dimension as a positive whole number.
     */
    private function toWholeDimension($value) {
        $value = (int) floor((float) $value);

        return $value > 0 ? $value : 1;
    }

}
