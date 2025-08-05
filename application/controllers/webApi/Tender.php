<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Tender extends CI_Controller {

	public function __construct() {
        parent::__construct();
		header("Access-Control-Allow-Origin: *"); // Allow all domains
        header("Access-Control-Allow-Methods: POST, OPTIONS"); // Allow specific methods
        header("Access-Control-Allow-Headers: Content-Type");
		if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        header("Content-Length: 0");
        header("Content-Type: application/json; charset=utf-8");
        exit(0);
        }
		if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $response = array(
                'status' => false,
                'message' => 'Only POST method is allowed'
            );
            echo json_encode($response);
            exit;
        }
		//   *********   Auth Token Validation    ********** //
       $headers = $this->input->request_headers();
	   $authHeader = isset($headers['Authorization']) ? $headers['Authorization'] : '';

		if (preg_match('/Bearer\s(\S+)/', $authHeader, $matches)) {
			$token = $matches[1];
			$user = $this->User_model->get_user_by_token($token);
			if ($user) {
				$this->user = $user;
				return;
			}
		}

		http_response_code(401);
		header('Content-Type: application/json');
		echo json_encode([
			'status' => 0,
			'error_code' => 401,
			'message' => 'Unauthorized or Token Expired'
		]);
		exit;
		$this->load->helper('pdf');
    }
	//  ******  Assistant Engineer List *********   //
	public function assist_eng_list() {
		
		$sql = "SELECT id as assistant_eng_id,user_id,name FROM td_user where user_type = 'F' and user_status = 'A' ";
		$result_data = $this->db->query($sql)->result(); 
		if (!empty($result_data)) {
			echo json_encode(['status' => 1, 'message' => $result_data]);
		} else {
			echo json_encode(['status' => 0, 'message' => 'No data found']);
		}
    }
	//  ******  Tender List *********   //
	public function tender_list() {
		
	    $sql = "SELECT 
				b.admin_approval_dt,
				b.scheme_name,
				c.sector_desc AS sector_name,
				d.fin_year,
				b.project_id,
				GROUP_CONCAT(DISTINCT e.dist_name ORDER BY e.dist_name SEPARATOR ', ') AS dist_name,
				GROUP_CONCAT(DISTINCT f.block_name ORDER BY f.block_name SEPARATOR ', ') AS block_name,
				a.approval_no,a.edit_flag
			FROM td_tender a
			JOIN td_admin_approval b ON a.approval_no = b.approval_no
			JOIN md_sector c ON b.sector_id = c.sl_no
			JOIN md_fin_year d ON b.fin_year = d.sl_no

			-- Updated joins for multiple districts
			LEFT JOIN td_admin_approval_dist bd ON b.approval_no = bd.approval_no
			LEFT JOIN md_district e ON bd.dist_id = e.dist_code

			-- Updated joins for multiple blocks
			LEFT JOIN td_admin_approval_block bb ON b.approval_no = bb.approval_no
			LEFT JOIN md_block f ON bb.block_id = f.block_id

			GROUP BY 
				b.admin_approval_dt,
				b.scheme_name,
				c.sector_desc,
				d.fin_year,
				b.project_id,
				a.approval_no,a.edit_flag";
					$result_data = $this->db->query($sql)->result(); 
				
			if (!empty($result_data)) {
				echo json_encode(['status' => 1, 'message' => $result_data,'folder_name'=>'uploads/fund/']);
			} else {
				echo json_encode(['status' => 0, 'message' => 'No data found']);
			}
    }

	


    // ****************************  Tender Formalities  *******************   //
	public function tend_add() {

		$this->form_validation->set_rules('approval_no', 'approval_no', 'required');
		$this->form_validation->set_rules('tender_id', 'tender_id', 'required');
	//	$this->form_validation->set_rules('tender_date', 'tender_date', 'required');
	//	$this->form_validation->set_rules('e_nit_no', 'e_nit_no', 'required');
	//	$this->form_validation->set_rules('invite_auth', 'invite_auth', 'required');
	//	$this->form_validation->set_rules('mat_date', 'mat_date', 'required');
	//	$this->form_validation->set_rules('wo_date', 'wo_date', 'required');
	//	$this->form_validation->set_rules('comp_date_apprx', 'comp_date_apprx', 'required');
	//	$this->form_validation->set_rules('amt_put_to_tender', 'amt_put_to_tender', 'required');
	//	$this->form_validation->set_rules('dlp', 'dlp', 'required');
	    
		if ($this->form_validation->run() == FALSE) {
			echo json_encode([
				'status' => 0,
				'message' => validation_errors()
			]);
		}else{
	
				$upload_paths = []; // Store file paths
				// Load Upload Library
				$this->load->library('upload');
				// File fields to process
				$file_fields = ['tender_notice', 'wo_copy'];
			
				// foreach ($file_fields as $field_name) {
				// 	if(!empty($_FILES[$field_name]['tmp_name'])) {
				// 		$tmp_path = $_FILES[$field_name]['tmp_name'];
				// 		if (validate_pdf_content_buffer($tmp_path) == 0) {
				// 			echo json_encode([
				// 				'status' => 0,
				// 				'message' => "Malicious content detected in file: $field_name"
				// 			]);
				// 			return; // Stop further processing
				// 		}
				// 	}
				// }
			
				$app_res_data = $this->Master->f_select('td_tender','IFNULL(MAX(sl_no), 0) + 1 AS sl_no',NULL,1);
				
				foreach ($file_fields as $field) {
					if (!empty($_FILES[$field]['name'])) {
						$config['upload_path']   = './uploads/tender/'; // Folder to store files
						$config['allowed_types'] = 'pdf'; // Allow only PDFs
						$config['max_size']      = 20480; // Max file size (2MB)
						$config['encrypt_name']  = TRUE; // Encrypt filename for security
			
						$this->upload->initialize($config); // Initialize config for each file
			
						if (!$this->upload->do_upload($field)) {
							echo json_encode([
								'status' => false,
								'message' => "Error uploading {$field}: " . $this->upload->display_errors()
							]);
							return;
						}
			
						// Store uploaded file path
						$fileData = $this->upload->data();
						$upload_paths[$field] = $fileData['file_name'];
						//$upload_paths[$field] = 'uploads/' . $fileData['file_name'];
					} else {
						$upload_paths[$field] = null; // No file uploaded
					}
				}
				// Insert into database
				$data = [
					'approval_no' => $this->input->post('approval_no'),
					'sl_no' => $app_res_data->sl_no,
					'tender_date' => $this->input->post('tender_date'),
					'e_nit_no' => $this->input->post('e_nit_no'),
					'tender_notice' => $upload_paths['tender_notice'],
					'invite_auth' => $this->input->post('invite_auth'),
					'mat_date' => $this->input->post('mat_date'),
					'wo_date' => $this->input->post('wo_date'),
					'wo_copy' => $upload_paths['wo_copy'],
					'wo_value' => $this->input->post('wo_value'),
					'comp_date_apprx' => $this->input->post('comp_date_apprx'),
					'tender_status' => $this->input->post('tender_status'),
					'amt_put_to_tender' => $this->input->post('amt_put_to_tender'),
					'dlp' => $this->input->post('dlp'),
					'add_per_security' => $this->input->post('add_per_security'),
					'emd' => $this->input->post('emd'),
					'date_of_refund' => $this->input->post('date_of_refund'),
					'tender_id' => $this->input->post('tender_id'),
					'assistant_eng_id' => $this->input->post('assistant_eng_id'),
					'agency_id'	=> $this->input->post('agency_id'),
					'tend_status' => $this->input->post('tend_status'),
					'call_id' => $this->input->post('call_id'),
					'remarks' => $this->input->post('remarks'),
					'created_by' => $this->input->post('created_by'),
					'created_at' => date('Y-m-d h:i:s'),
				];
			
				$id = $this->db->insert('td_tender', $data);
				if($id){
					echo json_encode([
						'status' => 1,
						'data' => 'Files uploaded successfully!',
						'file_paths' => $upload_paths
					]);
				}else{
					echo json_encode([
						'status' => 0,
						'data' => 'Something Went Wrong',
						'file_paths' => $upload_paths
					]);
				}
	    }
	}
     // **********   Tender Single Data usig approval_no, project_id **********
	public function proj_approv_list() {
		$json_data = file_get_contents("php://input");
		$data = json_decode($json_data, true);
		$where = array('a.sector_id = b.sl_no' => NULL,'a.account_head = c.sl_no' => NULL,'a.ps_id = d.id' => NULL,'a.gp_id = e.gp_id' => NULL);
        // Check if JSON decoding was successful
		if (!$data) {
			echo json_encode([
				'status' => false,
				'message' => 'Invalid JSON data'
			]);
			return;
		}
		$project_id = $data['project_id'] ?? null;
		$approval_no = $data['approval_no'] ?? null;

		if ($project_id === null) {
			echo json_encode([
				'status' => false,
				'message' => 'Missing project_id'
			]);
			return;
		}
		if ($project_id > 0) {
			$where = array_merge($where, ['a.project_id' => $project_id]); 
		}
		if ($approval_no > 0) {
			$where = array_merge($where, ['a.approval_no' => $approval_no]); 
		}
		
		$result_data = $this->Master->f_select('td_admin_approval a ,md_sector b ,md_account c,md_police_station d,md_gp e', 'a.approval_no,a.scheme_name,b.sector_desc as sector_name,(a.sch_amt+a.cont_amt) as tot_amt,a.project_id,c.account_head,,d.ps_name,e.gp_name,a.jl_no,a.mouza,a.dag_no,a.khatian_no,a.area ', $where, NULL);

		$response = (!empty($result_data)) 
			? ['status' => 1, 'message' => $result_data,'OPERATION_STATUS' => 'add'] 
			: ['status' => 0, 'message' => 'No data found'];
	
		$this->output
			->set_content_type('application/json')
			->set_output(json_encode($response));
    }
    // **********   Tender Single Data usig approval_no, sl_no **********
	public function tender_single_data() {
		$where = [];
		$approval_no = $this->input->post('approval_no');
		$sl_no = $this->input->post('sl_no');
	   
		$where['approval_no'] = $approval_no;
		$where['sl_no'] = $sl_no;
		$result_data = $this->Master->f_select('td_tender', '*', $where, 1);
		$response = (!empty($result_data)) 
			? ['status' => 1, 'message' => $result_data] 
			: ['status' => 0, 'message' => 'No data found'];
	
		$this->output
			->set_content_type('application/json')
			->set_output(json_encode($response));
	}
	//  ******  Tender List Project Wise *********   //
	public function tender_list_proj() {
		$where = [];
		$approval_no = $this->input->post('approval_no');
		//$where['approval_no'] = $approval_no;
		//$where = array('a.assistant_eng_id=b.id' => NULL,'a.approval_no'  => $approval_no);
		// $result_data = $this->Master->f_select('td_tender a,td_user b', 'a.*,b.name as assistant_eng_name,b.user_id as assistant_eng_userid', $where, 0);
		$sql = "SELECT 
				a.*, 
				b.name AS assistant_eng_name, 
				b.user_id AS assistant_eng_userid,
				c.agency_name AS agency_name
			FROM 
				td_tender a
			LEFT JOIN 
				td_user b ON a.assistant_eng_id = b.id
			LEFT JOIN
			     md_agency c ON a.agency_id = c.agency_id
			WHERE 
				a.approval_no = ?";

        $result_data = $this->db->query($sql, array($approval_no))->result();		
		//echo $this->db->last_query();die();
		$response = (!empty($result_data)) 
			? ['status' => 1, 'message' => $result_data] 
			: ['status' => 0, 'message' => 'No data found'];
	
		$this->output
			->set_content_type('application/json')
			->set_output(json_encode($response));
	}
	//  ******  Tender Edit *********   //
	public function tend_edit() {

		$this->form_validation->set_rules('approval_no', 'Approval No', 'required');
		$this->form_validation->set_rules('modified_by', 'created_by', 'required');
		$this->form_validation->set_rules('sl_no', 'Sl No', 'required');
		$this->form_validation->set_rules('tender_date', 'Tender', 'required');
		$this->form_validation->set_rules('e_nit_no', 'e_nit_no', 'required');
		$this->form_validation->set_rules('invite_auth', 'invite_auth', 'required');
		$this->form_validation->set_rules('mat_date', 'mat_date', 'required');
		$this->form_validation->set_rules('wo_date', 'wo_date', 'required');
		$this->form_validation->set_rules('comp_date_apprx', 'comp_date_apprx', 'required');
		$this->form_validation->set_rules('amt_put_to_tender', 'amt_put_to_tender', 'required');
		$this->form_validation->set_rules('dlp', 'dlp', 'required');
		
		if ($this->form_validation->run() == FALSE) {
			echo json_encode([
				'status' => 0,
				'message' => validation_errors()
			]);
		}else{
			$upload_paths = []; // Store file paths
			// Load Upload Library
			$this->load->library('upload');
			// File fields to process
			$file_fields = ['tender_notice', 'wo_copy'];
			foreach ($file_fields as $field_name) {
				if(!empty($_FILES[$field_name]['tmp_name'])) {
					$tmp_path = $_FILES[$field_name]['tmp_name'];
					if (validate_pdf_content_buffer($tmp_path) == 0) {
						echo json_encode([
							'status' => 0,
							'message' => "Malicious content detected in file: $field_name"
						]);
						return; // Stop further processing
					}
				}
			}
	
			foreach ($file_fields as $field) {
				if (!empty($_FILES[$field]['name'])) {
					$config['upload_path']   = './uploads/tender/'; // Folder to store files
					$config['allowed_types'] = 'pdf'; // Allow only PDFs
					$config['max_size']      = 20480; // Max file size (2MB)
					$config['encrypt_name']  = TRUE; // Encrypt filename for security
		
					$this->upload->initialize($config); // Initialize config for each file
		
					if (!$this->upload->do_upload($field)) {
						echo json_encode([
							'status' => false,
							'message' => "Error uploading {$field}: " . $this->upload->display_errors()
						]);
						return;
					}
		
					// Store new file name
					$fileData = $this->upload->data();
					$upload_paths[$field] = $fileData['file_name'];
				} else {
					// Keep the existing filename if no new file is uploaded
					//$upload_paths[$field] = $this->input->post($field . '_name') ?? $app_res_data->$field;
				}
			}
	
			// Prepare data array for update
			$data = [
				'e_nit_no' => $this->input->post('e_nit_no'),
				'tender_date' => $this->input->post('tender_date'),
				'invite_auth' => $this->input->post('invite_auth'),
				'mat_date' => $this->input->post('mat_date'),
				'wo_date' => $this->input->post('wo_date'),
				'wo_value' => $this->input->post('wo_value'),
				'comp_date_apprx' => $this->input->post('comp_date_apprx'),
				'tender_status' => $this->input->post('tender_status'),
				'amt_put_to_tender' => $this->input->post('amt_put_to_tender'),
				'dlp' => $this->input->post('dlp'),
				'add_per_security' => $this->input->post('add_per_security'),
				'emd' => $this->input->post('emd'),
				'date_of_refund' => $this->input->post('date_of_refund'),
				'tender_id' => $this->input->post('tender_id'),
				'assistant_eng_id' => $this->input->post('assistant_eng_id'),
				'agency_id'	=> $this->input->post('agency_id'),
				//'tend_status' => $this->input->post('tend_status'),
			//	'call_id' => $this->input->post('call_id'),
			//	'remarks' => $this->input->post('remarks'),
				'edit_flag' => 'N',
				'modified_by' => $this->input->post('modified_by'),
				'modified_at' => date('Y-m-d H:i:s')
			];
	
			// Conditionally add file fields if they exist in $upload_paths
			if (!empty($upload_paths['tender_notice'])) {
				$data['tender_notice'] = $upload_paths['tender_notice'];
			}
			if (!empty($upload_paths['wo_copy'])) {
				$data['wo_copy'] = $upload_paths['wo_copy'];
			}
		
			// Define where condition for update
			$where = [
				'approval_no' => $this->input->post('approval_no'),
				'sl_no' => $this->input->post('sl_no')
			];
		
			// Update data in the database
			$this->Master->f_edit('td_tender', $data, $where);
		
			echo json_encode([
				'status' => true,
				'message' => 'Tender updated successfully!',
				'file_names' => $upload_paths
			]);
	   }
	}

	//  ******  Tender Progress List *********   //

	public function progress_list() {
		$where = array('a.approval_no = b.approval_no' => NULL,'b.sector_id = c.sl_no' => NULL,
		               'b.fin_year = d.sl_no' => NULL,'b.district_id = e.dist_code' => NULL,
					   'b.block_id = f.block_id' => NULL,'b.impl_agency = g.id' => NULL);
		$where2 = array('a.approval_no = b.approval_no' => NULL);			   
		$approval_no = $this->input->post('approval_no');
		$project_id  = $this->input->post('project_id');
		$where3 = array('a.approval_no = b.approval_no' => NULL);	
		if ($project_id > 0) {
			$where = array_merge($where, ['b.project_id' => $project_id]); 
			$where2 = array_merge($where2, ['b.project_id' => $project_id]);
			$where3 = array_merge($where3, ['a.project_id' => $project_id]);
		}
		if ($approval_no > 0) {
			$where = array_merge($where, ['b.approval_no' => $approval_no]); 
			$where2 = array_merge($where2, ['b.approval_no' => $approval_no]);
			$where3 = array_merge($where3, ['a.approval_no' => $approval_no]);
		}
		
		$result_data = $this->db->query("SELECT a.admin_approval_dt, a.scheme_name,
										a.project_id,a.sch_amt,a.cont_amt,a.approval_no,a.edit_flag,
										b.sector_desc AS sector_name,c.fin_year,g.agency_name,
										GROUP_CONCAT(DISTINCT e.dist_name ORDER BY e.dist_name SEPARATOR ', ') AS dist_name,
										GROUP_CONCAT(DISTINCT f.block_name ORDER BY f.block_name SEPARATOR ', ') as block_name
										FROM td_admin_approval a
										INNER JOIN md_sector b ON a.sector_id = b.sl_no
										INNER JOIN md_fin_year c ON a.fin_year = c.sl_no
										INNER JOIN td_admin_approval_dist pd ON a.approval_no = pd.approval_no
										JOIN md_district e ON pd.dist_id = e.dist_code 
										JOIN td_admin_approval_block pb ON a.approval_no = pb.approval_no
										JOIN md_block f ON pb.block_id = f.block_id 
										INNER JOIN md_proj_imp_agency g ON a.impl_agency = g.id 
										WHERE a.approval_no = $approval_no group by a.admin_approval_dt, 
										a.scheme_name,
										a.project_id,a.sch_amt,a.cont_amt,a.approval_no,
										b.sector_desc,
										c.fin_year,g.agency_name")->result();

		$image_data = $this->Master->f_select('td_progress a,td_admin_approval b', 'a.approval_no,a.visit_no,a.progress_percent,a.progressive_percent,a.pic_path,a.created_by as visit_by,a.created_at as visit_dt,a.address,ifnull(a.actual_date_comp,"")actual_date_comp,ifnull(a.remarks,"")remarks,proj_comp_status', array_merge($where2, ['1 limit 6' => NULL]), NULL);
		$wo_date = $this->Master->f_select('td_admin_approval a,td_tender b', 'b.wo_date,b.comp_date_apprx', array_merge($where3,['1 order by b.tender_date desc limit 1'=>NULL]), NULL);
		$fund_total = $this->Master->f_select('td_fund_receive','ifnull(sum(sch_amt),0) tot_sch_amt,ifnull(sum(cont_amt),0) tot_cont_amt' ,array('approval_no' => $approval_no) , NULL);
		$expense_total = $this->Master->f_select('td_expenditure','ifnull(sum(sch_amt),0) tot_sch_amt,ifnull(sum(cont_amt),0) tot_cont_amt' ,array('approval_no' => $approval_no) , NULL);
		
		$response = (!empty($result_data)) 
			? ['status' => 1, 'message' => array_merge($result_data,$wo_date),'prog_img'=>$image_data,'OPERATION_STATUS' => 'edit','folder_name'=>'uploads/progress_image/','fund_total'=>$fund_total,'expense_total'=>$expense_total] 
			: ['status' => 0, 'message' => 'No data found'];
	
		$this->output
			->set_content_type('application/json')
			->set_output(json_encode($response));
    }

	//  ******  Project Tender Detail *********   //
	public function projTender() {
		   
		$approval_no = $this->input->post('approval_no');
		$result_data = $this->db->query("SELECT a.admin_approval_dt, a.scheme_name,
										a.project_id,a.sch_amt,a.cont_amt,a.approval_no,a.edit_flag,
										b.sector_desc AS sector_name,c.fin_year,g.agency_name,h.wo_value,h.wo_date,
										GROUP_CONCAT(DISTINCT e.dist_name ORDER BY e.dist_name SEPARATOR ', ') AS dist_name,
										GROUP_CONCAT(DISTINCT f.block_name ORDER BY f.block_name SEPARATOR ', ') as block_name
										FROM td_admin_approval a
										INNER JOIN md_sector b ON a.sector_id = b.sl_no
										INNER JOIN md_fin_year c ON a.fin_year = c.sl_no
										INNER JOIN td_admin_approval_dist pd ON a.approval_no = pd.approval_no
										JOIN md_district e ON pd.dist_id = e.dist_code 
										JOIN td_admin_approval_block pb ON a.approval_no = pb.approval_no
										JOIN md_block f ON pb.block_id = f.block_id 
										INNER JOIN md_proj_imp_agency g ON a.impl_agency = g.id
										INNER JOIN td_tender h ON a.approval_no = h.approval_no 
										WHERE a.approval_no = $approval_no AND h.tender_status= 'M' group by a.admin_approval_dt, 
										a.scheme_name,h.wo_value,
										a.project_id,a.sch_amt,a.cont_amt,a.approval_no,
										b.sector_desc,
										c.fin_year,g.agency_name")->result();

		$response = (!empty($result_data)) 
			? ['status' => 1, 'message' => $result_data] 
			: ['status' => 0, 'message' => 'No data found'];
	
		$this->output
			->set_content_type('application/json')
			->set_output(json_encode($response));
    }
	//  ******  Progress List *********   //
	public function prog_ls() {

		$result_data = $this->db->query("SELECT a.admin_approval_dt, a.scheme_name,
			a.project_id,a.sch_amt,a.cont_amt,a.approval_no,
			b.sector_desc AS sector_name,c.fin_year,g.agency_name,
			GROUP_CONCAT(DISTINCT e.dist_name ORDER BY e.dist_name SEPARATOR ', ') AS dist_name,
			GROUP_CONCAT(DISTINCT f.block_name ORDER BY f.block_name SEPARATOR ', ') as block_name
			FROM td_admin_approval a
			INNER JOIN md_sector b ON a.sector_id = b.sl_no
			INNER JOIN md_fin_year c ON a.fin_year = c.sl_no
			INNER JOIN td_progress d ON a.approval_no = d.approval_no
			INNER JOIN td_admin_approval_dist pd ON a.approval_no = pd.approval_no
			JOIN md_district e ON pd.dist_id = e.dist_code 
			JOIN td_admin_approval_block pb ON a.approval_no = pb.approval_no
			JOIN md_block f ON pb.block_id = f.block_id 
			INNER JOIN md_proj_imp_agency g ON a.impl_agency = g.id 
			group by a.admin_approval_dt, 
			a.scheme_name,
			a.project_id,a.sch_amt,a.cont_amt,a.approval_no,
			b.sector_desc,
			c.fin_year,g.agency_name")->result();

		if (!empty($result_data)) {
			echo json_encode(['status' => 1, 'message' => $result_data,'folder_name'=>'uploads/fund/']);
		} else {
			echo json_encode(['status' => 0, 'message' => 'No data found']);
		}
    }

	
}
