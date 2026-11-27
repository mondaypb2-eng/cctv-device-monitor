import sys
import base64
from onvif import ONVIFCamera

def reboot_camera(ip, username_b64, password_b64):
    try:
        username = base64.b64decode(username_b64).decode()
        password = base64.b64decode(password_b64).decode()

        # เชื่อมต่อกล้องผ่าน ONVIF
        cam = ONVIFCamera(ip, 80, username, password)
        devicemgmt = cam.create_devicemgmt_service()
        devicemgmt.SystemReboot()  # สั่งรีบูต
        print("OK")
    except Exception as e:
        print(f"ERROR: {str(e)}")

if __name__ == "__main__":
    if len(sys.argv) < 4:
        print("ERROR: missing args")
        sys.exit(1)

    ip = sys.argv[1]
    user_b64 = sys.argv[2]
    pass_b64 = sys.argv[3]
    reboot_camera(ip, user_b64, pass_b64)
