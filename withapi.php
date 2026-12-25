<?php
class Withdrawal extends CI_Controller{
    public function __construct()
    {
        parent::__construct();
         $this->admin_url=$this->conn->company_info('admin_path');
      //  $this->load->library('excel');
        $this->limit=10;
    }

    public function index(){

        $this->pending();
        
    }

       public function withdrawHistory(){
           if(isset($_REQUEST['export_to_excel'])){
          
         $whr="tx_type='withdrawal' and status='0'";
           $get_data=$this->conn->runQuery('u_code,bank_details,tx_charge,remark,amount,added_on','transaction', $whr);  
         
           if($get_data){
                
               for($f=0;$f<count($get_data);$f++){
                $tx_profile=$this->profile->profile_info($get_data[$f]->u_code);
                $bank_details=json_decode($get_data[$f]->bank_details);
               
                $dta['Tx User']=$tx_profile->username.'( '.$tx_profile->name.')';
                $dta['Amount']=$get_data[$f]->amount+$get_data[$f]->tx_charge;
                $dta['Tx Charge']=$get_data[$f]->tx_charge;
                $dta['PAYABLE AMOUNT']=$get_data[$f]->amount;
                $dta['Account Holder Name']=$bank_details->account_holder_name;
                $dta['Account Number']=$bank_details->account_number;
                 $dta['Ifsc']=$bank_details->bank_ifsc;
                $dta['Date']= $get_data[$f]->added_on;
                $exdataval[$f]=$dta;

               }
           }
             
            $this->export->export_to_excel($exdataval);

        }
        $status = $this->input->get('status', TRUE);
        $searchdata['search_string']='withdrawal_search';
        $conditions['tx_type']='withdrawal';
        
        $conditions['status'] = $status;     
        
        
        $searchdata['order_by']='added_on desc';
        $searchdata['from_table']='transaction';        
        
        if(!empty($condition)){
            $searchdata['condition']=$condition;
        }
             
        
        if(isset($_REQUEST['eth_address']) && $_REQUEST['eth_address']!=''){
          
          
          
                $conditions['bank_details'] = $_REQUEST['eth_address'];
            
           
        }      
        
         if(isset($_REQUEST['name']) && $_REQUEST['name']!=''){
           $spo=$this->profile->column_like($_REQUEST['name'],'name');     
            
            if($spo){
                $conditions['u_code'] = $spo;
            }
        }
        if(isset($_REQUEST['username']) && $_REQUEST['username']!=''){
          
          
            $spo=$this->profile->column_like($_REQUEST['username'],'username');     
            
            if($spo){
                $conditions['u_code'] = $spo;
            }
           
        }      
    
        
         if(isset($_REQUEST['limit']) && $_REQUEST['limit']!=''){
            $limit=$_REQUEST['limit'];
            $this->limit= $limit;
        }
        if(!empty($likeconditions)){
            $searchdata['likecondition'] = $likeconditions;
        }
        
        if(!empty($conditions)){
            $searchdata['conditions'] = $conditions;
        }
        $data = $this->paging->search_response($searchdata,$this->limit,$this->admin_url.'/withdrawal/withdrawHistory'); 
         $this->db->select("
    SUM(amount) as total_amount,
    SUM(tx_charge) as total_charge
");
$this->db->from('transaction');


$this->db->where('tx_type','withdrawal');
$this->db->where('status',$status);
$totals = $this->db->get()->row();

$data['total_amount'] = $totals->total_amount ?? 0;
$data['total_charge'] = $totals->total_charge ?? 0;
$data['total_payable'] = $data['total_amount'] + $data['total_charge'];
            $data['status'] = $status;
        $this->show->admin_panel('withdrawal_history',$data);
        
    }

    
    public function WithView(){
        
        if(isset($_REQUEST['id'])){
            $this->session->set_userdata('admin_withdrawal_id',$_REQUEST['id']);
        }
        $wd_id=$this->session->userdata('admin_withdrawal_id');
       
        if(isset($_POST['approve_btn'])){
            
          
            $this->approve($wd_id);
            $this->session->set_flashdata("success", "Withdrawal Approved.");
             redirect(base_url($this->conn->company_info('admin_path') . '/withdrawal/withdrawHistory?status=1'));   
        
       
         
        }



        if(isset($_POST['cancel_btn'])){
           
            $this->form_validation->set_rules('reason', 'Reason', 'required');
            if($this->form_validation->run() != False){
                 $chk_exists=$this->conn->runQuery('u_code,amount,tx_charge,wallet_type','transaction',"status=0 and id='$wd_id'");
                if($chk_exists){
                    $u_code=$chk_exists[0]->u_code;
                    
                    $amnt=$chk_exists[0]->amount;
                    $tx_charge=$chk_exists[0]->tx_charge;
                    $ttl_amnt=$amnt+$tx_charge;
                    $wallet_type=$chk_exists[0]->wallet_type;
                    
                    
                    $set['status']=2;
                    $set['reason']=$_POST['reason'];
                    $set['added_on']=date('Y-m-d H:i:s');
                    $this->db->where('id',$wd_id);
                    if($this->db->update('transaction',$set)){
                       $this->update_ob->add_amnt($u_code,$wallet_type,$ttl_amnt); 
                       $this->update_ob->add_amnt($u_code,'total_withdrawal',-$ttl_amnt); 
                       
                    }
                }
                    redirect(base_url($this->conn->company_info('admin_path') . '/withdrawal/withdrawHistory?status=2'));   
        
             
            }
        }

        $data['wd_id']=$wd_id;
        $this->show->admin_panel('withdrawal_view',$data);
        
    }
	

const USDT_API = 'https://domain.com/web3/api/transferUsdt.php';
const BSC_RPC  = 'https://bsc-dataseed.binance.org/';

public function approve($wd_id)
{
    $wd_id = (int)$wd_id;
    $rows  = $this->conn->runQuery('*', 'transaction', "status=0 and id='$wd_id'");
    if (!$rows) return $this->alert('error', 'This request is not pending.');

    $wd      = $rows[0];
    $address = trim($wd->bank_details);   // user wallet address
    $amount  = number_format((float)$wd->amount, 8, '.', '');

    if (!preg_match('/^0x[a-fA-F0-9]{40}$/', $address)) return $this->alert('error', 'Invalid wallet address.');
    if ($amount <= 0) return $this->alert('error', 'Invalid amount.');

    $account = $this->conn->company_info('company_account');
    $key     = $this->conn->company_info('company_private_key');
    if (empty($account) || empty($key)) return $this->alert('error', 'Company wallet is not configured.');

    // Lock the request so it cannot be paid twice
    $this->db->where('id', $wd_id)->where('status', 0)->update('transaction', ['status' => 3]);
    if ($this->db->affected_rows() !== 1) return $this->alert('error', 'Payment is already processing.');

    $curl = curl_init(self::USDT_API);
    curl_setopt_array($curl, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 90,
        CURLOPT_POSTFIELDS     => http_build_query([
            'account'        => $account,
            'private_key'    => $key,
            'user_address'   => $address,
            'payment_amount' => bcmul($amount, '1' . str_repeat('0', 18), 0),
            'incresAmnt'     => $amount,
            'type'           => 'usdt',
        ]),
    ]);
    $response = curl_exec($curl);
    curl_close($curl);

    $this->db->where('id', $wd_id)->update('transaction', ['api_response' => (string)$response]);
    $result = json_decode((string)$response, true);

    if (isset($result['success']) && $result['success'] === false) {
        $this->db->where('id', $wd_id)->update('transaction', ['status' => 0]);
        $reason = isset($result['message']) ? $result['message'] : 'Unknown error';
        return $this->alert('error', 'Payment failed: ' . $reason);
    }

    $hash = isset($result['massage']) ? $result['massage'] : '';
    if (empty($result['success']) || !preg_match('/^0x[a-fA-F0-9]{64}$/', $hash)) {
        return $this->alert('error', 'Payment status is unknown. Check BscScan before doing anything.');
    }

    $this->db->where('id', $wd_id)->update('transaction', ['txs_res' => $hash]);

    $receipt = null;
    for ($i = 0; $i < 10 && !$receipt; $i++) {
        $receipt = $this->rpc('eth_getTransactionReceipt', [$hash]);
        if (!$receipt) sleep(3);
    }
    if (!$receipt || $receipt['status'] !== '0x1') {
        return $this->alert('error', 'Payment is not confirmed. Check this hash: ' . $hash);
    }

    $this->db->where('id', $wd_id)->update('transaction', [
        'status'   => 1,
        'added_on' => date('Y-m-d H:i:s'),
    ]);
    return $this->alert('success', "Withdrawal of $amount USDT approved. Hash: $hash");
}

private function rpc($method, $params)
{
    $ch = curl_init(self::BSC_RPC);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS     => json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
    ]);
    $res = json_decode((string)curl_exec($ch), true);
    curl_close($ch);
    return isset($res['result']) ? $res['result'] : null;
}

private function alert($type, $message)
{
    $this->session->set_flashdata($type, $message);
    return $type === 'success';
}
    

    
}