<?php
require_once __DIR__ . '/../../core/Controller.php';

class ChatbotController extends Controller {
    
    public function getResponse($message) {
        $message = strtolower(trim($message));
        
        $responses = [
            'xin chào' => 'Xin chào! Tôi là trợ lý ảo của CDKTKT. Tôi có thể giúp gì cho bạn?',
            'giờ làm việc' => 'Giờ làm việc: Thứ 2 - Thứ 6: 8h00 - 17h00. Thứ 7 - CN: Nghỉ',
            'liên hệ' => 'Email: cdktkt@example.com<br>Điện thoại: 0123456789',
            'đăng ký hoạt động' => 'Để đăng ký hoạt động, bạn cần đăng nhập vào hệ thống, vào mục Hoạt động và nhấn nút Đăng ký.',
            'điểm rèn luyện' => 'Điểm rèn luyện được tính dựa trên các hoạt động đoàn bạn tham gia. Mỗi hoạt động có số điểm khác nhau.',
            'đoàn phí' => 'Đoàn phí được thu theo quy định. Vui lòng liên hệ Ban chấp hành để biết thêm chi tiết.',
            'quên mật khẩu' => 'Bạn có thể nhấn vào "Quên mật khẩu" ở trang đăng nhập để được hỗ trợ.',
        ];
        
        foreach ($responses as $key => $response) {
            if (strpos($message, $key) !== false) {
                return $response;
            }
        }
        
        if (strpos($message, 'cảm ơn') !== false || strpos($message, 'thanks') !== false) {
            return 'Không có gì! Nếu cần hỗ trợ thêm, hãy liên hệ với chúng tôi nhé!';
        }
        
        return 'Xin lỗi, tôi chưa hiểu câu hỏi của bạn. Bạn có thể hỏi về: giờ làm việc, liên hệ, đăng ký hoạt động, điểm rèn luyện, đoàn phí.';
    }
    
    public function saveConversation($userId, $message, $response) {
        $stmt = $this->db->prepare("INSERT INTO chatbot_logs (user_id, message, response) VALUES (?, ?, ?)");
        return $stmt->execute([$userId, $message, $response]);
    }
}

