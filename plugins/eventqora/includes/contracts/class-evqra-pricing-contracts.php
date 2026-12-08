<?php
/**
 * Structured pricing boundary for EventQora Core and extensions.
 */
if (!defined('ABSPATH')) { exit; }

final class EVQRA_Pricing_Context {
    private $data;
    public function __construct(array $data = []) {
        $this->data = [
            'event_id'=>absint($data['event_id']??0),
            'occurrence_id'=>absint($data['occurrence_id']??0),
            'customer_id'=>absint($data['customer_id']??0),
            'customer_email'=>sanitize_email($data['customer_email']??''),
            'currency'=>strtoupper(sanitize_text_field($data['currency']??get_option('evqra_currency','USD'))),
            'ticket_lines'=>is_array($data['ticket_lines']??null)?array_values($data['ticket_lines']):[],
            'subtotal'=>(float)($data['subtotal']??0),
            'discounts'=>(float)($data['discounts']??0),
            'fees'=>(float)($data['fees']??0),
            'tax'=>(float)($data['tax']??0),
            'adjustments'=>(float)($data['adjustments']??0),
            'metadata'=>is_array($data['metadata']??null)?$data['metadata']:[]
        ];
    }
    public function all(){return $this->data;}
    public function get($key,$default=null){return array_key_exists($key,$this->data)?$this->data[$key]:$default;}
}

final class EVQRA_Pricing_Result {
    private $data;
    public function __construct(array $data = []) {
        $this->data=[
            'subtotal'=>round((float)($data['subtotal']??0),4),
            'discounts'=>round((float)($data['discounts']??0),4),
            'fees'=>round((float)($data['fees']??0),4),
            'tax'=>round((float)($data['tax']??0),4),
            'adjustments'=>round((float)($data['adjustments']??0),4),
            'total'=>round((float)($data['total']??0),4),
            'currency'=>strtoupper(sanitize_text_field($data['currency']??get_option('evqra_currency','USD'))),
            'errors'=>is_array($data['errors']??null)?$data['errors']:[],
            'metadata'=>is_array($data['metadata']??null)?$data['metadata']:[]
        ];
    }
    public function all(){return $this->data;}
    public function get($key,$default=null){return array_key_exists($key,$this->data)?$this->data[$key]:$default;}
    public function total(){return $this->data['total'];}
    public function errors(){return $this->data['errors'];}
}

interface EVQRA_Pricing_Service_Contract {
    public function calculate(EVQRA_Pricing_Context $context);
}

final class EVQRA_Pricing_Service implements EVQRA_Pricing_Service_Contract {
    public function calculate(EVQRA_Pricing_Context $context) {
        $data=$context->all();
        $currency=$data['currency'];
        if (!$currency || !preg_match('/^[A-Z]{3,8}$/',$currency)) {
            return new EVQRA_Pricing_Result(['currency'=>$currency,'errors'=>['invalid_currency']]);
        }
        $subtotal=0.0;
        $lines=[];
        foreach($data['ticket_lines'] as $index=>$line){
            if(!is_array($line)) continue;
            $quantity=absint($line['quantity']??0);
            $unit=round((float)($line['unit_price']??0),4);
            if($quantity<0 || $unit<0) return new EVQRA_Pricing_Result(['currency'=>$currency,'errors'=>['invalid_ticket_quantity_or_price']]);
            $line_subtotal=round($unit*$quantity,4);
            $lines[]=[
                'ticket_key'=>sanitize_key($line['ticket_key']??$line['ticket_id']??''),
                'ticket_id'=>absint($line['ticket_id']??0),
                'quantity'=>$quantity,
                'unit_price'=>$unit,
                'subtotal'=>$line_subtotal,
                'metadata'=>is_array($line['metadata']??null)?$line['metadata']:[]
            ];
            $subtotal+= $line_subtotal;
        }
        $data['ticket_lines']=$lines;
        $data['subtotal']=round($subtotal,4);
        $core_ticket_lines=$data['ticket_lines'];
        $core_currency=$data['currency'];
        $core_subtotal=$data['subtotal'];
        $data=apply_filters('evqra_pricing_context', $data, $context);
        $data['ticket_lines']=$core_ticket_lines;
        $data['currency']=$core_currency;
        $data['subtotal']=$core_subtotal;
        $data['discounts']=round(max(0,(float)($data['discounts']??0)),4);
        $data['fees']=round(max(0,(float)($data['fees']??0)),4);
        $data['tax']=round(max(0,(float)($data['tax']??0)),4);
        $data['adjustments']=round((float)($data['adjustments']??0),4);
        $data['total']=round(max(0,$data['subtotal']-$data['discounts']+$data['fees']+$data['tax']+$data['adjustments']),4);
        $result=new EVQRA_Pricing_Result($data);
        $filtered=apply_filters('evqra_pricing_result',$result,$context);
        if ($filtered instanceof EVQRA_Pricing_Result) {
            $data=$filtered->all();
            $data['subtotal']=$core_subtotal;
            $data['currency']=$core_currency;
            $data['discounts']=round(max(0,(float)($data['discounts']??0)),4);
            $data['fees']=round(max(0,(float)($data['fees']??0)),4);
            $data['tax']=round(max(0,(float)($data['tax']??0)),4);
            $data['adjustments']=round((float)($data['adjustments']??0),4);
            $data['total']=round(max(0,$data['subtotal']-$data['discounts']+$data['fees']+$data['tax']+$data['adjustments']),4);
            $data['ticket_lines']=$core_ticket_lines;
            return new EVQRA_Pricing_Result($data);
        }
        return $result;
    }
}
